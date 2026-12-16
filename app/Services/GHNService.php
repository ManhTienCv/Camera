<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GHNService
{
    private static function getBaseUrl(): string
    {
        return rtrim((string) config('services.ghn.base_url', 'https://online-gateway.ghn.vn/shiip/public-api/v2'), '/');
    }

    private static function getMasterDataBaseUrl(): string
    {
        $base = self::getBaseUrl();
        return preg_replace('#/v2$#', '/master-data', $base) ?: 'https://online-gateway.ghn.vn/shiip/public-api/master-data';
    }

    private static function getToken(): string
    {
        return trim((string) config('services.ghn.token', ''));
    }

    private static function getShopId(): int
    {
        return (int) config('services.ghn.shop_id', 0);
    }

    private static function getFromDistrictId(): int
    {
        return (int) config('services.ghn.from_district_id', 0);
    }

    private static function getFromWardCode(): string
    {
        return trim((string) config('services.ghn.from_ward_code', ''));
    }

    /**
     * Trích xuất to_district_id & to_ward_code của người nhận từ tham số hoặc metadata đơn hàng
     */
    private static function extractRecipientLocation($order, array $overrides = []): array
    {
        $toDistrictId = (int) ($overrides['to_district_id'] ?? ($order->to_district_id ?? 0));
        $toWardCode = trim((string) ($overrides['to_ward_code'] ?? ($order->to_ward_code ?? '')));

        if (($toDistrictId <= 0 || $toWardCode === '') && !empty($order->notes)) {
            if (preg_match('/\[GHN_DEST:(\d+):([A-Za-z0-9_-]+)\]/', (string) $order->notes, $matches)) {
                if ($toDistrictId <= 0) {
                    $toDistrictId = (int) $matches[1];
                }
                if ($toWardCode === '') {
                    $toWardCode = trim($matches[2]);
                }
            }
        }

        return [
            'to_district_id' => $toDistrictId,
            'to_ward_code' => $toWardCode,
        ];
    }

    /**
     * 1. Lấy danh sách Tỉnh / Thành phố từ GHN
     */
    public static function getProvinces(): array
    {
        $token = self::getToken();
        if ($token === '') {
            return [];
        }

        try {
            $response = Http::withHeaders([
                'Token' => $token,
            ])->timeout(10)->get(self::getMasterDataBaseUrl() . '/province');

            if ($response->successful()) {
                return $response->json('data') ?? [];
            }

            Log::warning('GHN getProvinces failed', ['status' => $response->status()]);
        } catch (\Throwable $e) {
            Log::error('GHN getProvinces error: ' . $e->getMessage());
        }

        return [];
    }

    /**
     * 2. Lấy danh sách Quận / Huyện
     */
    public static function getDistricts(int $provinceId): array
    {
        $token = self::getToken();
        if ($token === '' || $provinceId <= 0) {
            return [];
        }

        try {
            $response = Http::withHeaders([
                'Token' => $token,
            ])->timeout(10)->post(self::getMasterDataBaseUrl() . '/district', [
                'province_id' => $provinceId,
            ]);

            if ($response->successful()) {
                return $response->json('data') ?? [];
            }

            Log::warning('GHN getDistricts failed', ['status' => $response->status(), 'province_id' => $provinceId]);
        } catch (\Throwable $e) {
            Log::error('GHN getDistricts error: ' . $e->getMessage());
        }

        return [];
    }

    /**
     * 3. Lấy danh sách Phường / Xã
     */
    public static function getWards(int $districtId): array
    {
        $token = self::getToken();
        if ($token === '' || $districtId <= 0) {
            return [];
        }

        try {
            $response = Http::withHeaders([
                'Token' => $token,
            ])->timeout(10)->post(self::getMasterDataBaseUrl() . '/ward', [
                'district_id' => $districtId,
            ]);

            if ($response->successful()) {
                return $response->json('data') ?? [];
            }

            Log::warning('GHN getWards failed', ['status' => $response->status(), 'district_id' => $districtId]);
        } catch (\Throwable $e) {
            Log::error('GHN getWards error: ' . $e->getMessage());
        }

        return [];
    }

    /**
     * 4. Tính phí giao hàng nhanh chuẩn E-Commerce
     */
    public static function calculateFee(int $toDistrictId, string $toWardCode, int $weightGram = 1000, int $insuranceValue = 0): array
    {
        $token = self::getToken();
        $shopId = self::getShopId();
        $fromDistrictId = self::getFromDistrictId();

        if ($token !== '' && $shopId > 0 && $fromDistrictId > 0 && $toDistrictId > 0 && trim($toWardCode) !== '') {
            try {
                $response = Http::withHeaders([
                    'Token' => $token,
                    'ShopId' => $shopId,
                ])->timeout(10)->post(self::getBaseUrl() . '/shipping-order/fee', [
                    'from_district_id' => $fromDistrictId,
                    'service_type_id' => 2,
                    'to_district_id' => $toDistrictId,
                    'to_ward_code' => trim($toWardCode),
                    'weight' => max(200, $weightGram),
                    'insurance_value' => max(0, min($insuranceValue, 5000000)),
                ]);

                $data = $response->json();
                if ($response->successful() && isset($data['data']['total'])) {
                    return [
                        'success' => true,
                        'total' => (float) $data['data']['total'],
                        'service_fee' => (float) ($data['data']['service_fee'] ?? $data['data']['total']),
                        'insurance_fee' => (float) ($data['data']['insurance_fee'] ?? 0),
                        'expected_delivery_time' => $data['data']['expected_delivery_time'] ?? null,
                    ];
                }

                Log::warning('GHN calculateFee failed:', ['status' => $response->status(), 'response' => $data]);
            } catch (\Throwable $e) {
                Log::error('GHN calculateFee error: ' . $e->getMessage());
            }
        }

        // Fallback êm về cước nội bộ chuẩn trong cấu hình cửa hàng (mặc định 30.000đ)
        $policy = \App\Models\StoreSetting::getShippingPolicy();
        $fallbackFee = (float) ($policy['shippingFee'] ?? 30000);

        return [
            'success' => true,
            'total' => $fallbackFee,
            'service_fee' => $fallbackFee,
            'insurance_fee' => 0,
            'is_fallback' => true,
        ];
    }

    /**
     * 5. Tạo đơn vận chuyển sang Giao Hàng Nhanh (bắt buộc đúng địa chỉ quận/phường người nhận & có GHN_TOKEN)
     */
    public static function createShippingOrder($order, array $recipientOverrides = []): array
    {
        $token = self::getToken();
        $shopId = self::getShopId();

        if ($token === '' || $shopId <= 0) {
            Log::warning('GHN createShippingOrder skipped: GHN_TOKEN or GHN_SHOP_ID is not configured.');
            return [
                'success' => false,
                'message' => 'Hệ thống chưa cấu hình GHN_TOKEN hoặc GHN_SHOP_ID hợp lệ. Vui lòng cập nhật biến môi trường GHN để tạo vận đơn.',
            ];
        }

        $location = self::extractRecipientLocation($order, $recipientOverrides);
        $toDistrictId = $location['to_district_id'];
        $toWardCode = $location['to_ward_code'];

        if ($toDistrictId <= 0 || $toWardCode === '') {
            Log::info("GHN createShippingOrder skipped for order #{$order->id}: missing recipient to_district_id / to_ward_code.");
            return [
                'success' => false,
                'message' => 'Đơn hàng chưa có mã Quận/Huyện và Phường/Xã GHN hợp lệ của người nhận để tạo vận đơn tự động.',
            ];
        }

        $items = $order->items && count($order->items) > 0
            ? $order->items->map(function ($item) {
                return [
                    'name' => (string) $item->name,
                    'quantity' => max(1, (int) $item->quantity),
                    'price' => max(0, (int) round((float) $item->price)),
                    'weight' => 500,
                    'category' => [
                        'level1' => 'Máy ảnh & Phụ kiện',
                    ],
                ];
            })->toArray()
            : [
                [
                    'name' => 'Thiết bị máy ảnh CameraHub',
                    'quantity' => 1,
                    'price' => max(0, (int) round((float) $order->total_amount)),
                    'weight' => 500,
                ],
            ];

        $isCod = ($order->payment_method ?? 'cod') === 'cod';
        $codAmount = $isCod ? max(0, (int) round((float) $order->total_amount)) : 0;
        $paymentTypeId = $isCod ? 2 : 1; // 1: Người gửi trả cước, 2: Người nhận trả

        $storeSettings = \App\Models\StoreSetting::getAllPublic();
        $returnPhone = trim((string) config('services.ghn.return_phone', '')) ?: trim((string) ($storeSettings['phone'] ?? '19006868'));
        $returnAddress = trim((string) config('services.ghn.return_address', '')) ?: trim((string) ($storeSettings['address'] ?? 'TP. Hồ Chí Minh'));
        $cleanNote = trim((string) preg_replace('/\s*\[GHN_DEST:\d+:[A-Za-z0-9_-]+\]/', '', (string) ($order->notes ?? '')));

        $payload = [
            'payment_type_id' => $paymentTypeId,
            'note' => $cleanNote !== '' ? $cleanNote : ('Đơn hàng CameraHub #' . ($order->order_code ?: $order->id)),
            'required_note' => 'CHOXEMHANGKHONGTHU',
            'return_phone' => $returnPhone,
            'return_address' => $returnAddress,
            'to_name' => $order->customer_name ?: 'Khách hàng CameraHub',
            'to_phone' => (string) $order->customer_phone,
            'to_address' => (string) $order->shipping_address,
            'to_ward_code' => $toWardCode,
            'to_district_id' => $toDistrictId,
            'cod_amount' => $codAmount,
            'content' => 'Thiết bị máy ảnh, phụ kiện từ CameraHub',
            'weight' => max(500, count($items) * 500),
            'length' => 15,
            'width' => 15,
            'height' => 10,
            'service_type_id' => 2,
            'insurance_value' => max(0, min((int) round((float) $order->total_amount), 5000000)),
            'items' => $items,
        ];

        $fromDistrictId = self::getFromDistrictId();
        $fromWardCode = self::getFromWardCode();
        if ($fromDistrictId > 0) {
            $payload['from_district_id'] = $fromDistrictId;
        }
        if ($fromWardCode !== '') {
            $payload['from_ward_code'] = $fromWardCode;
        }

        try {
            $response = Http::withHeaders([
                'Token' => $token,
                'ShopId' => $shopId,
            ])->timeout(15)->post(self::getBaseUrl() . '/shipping-order/create', $payload);

            $data = $response->json();
            if ($response->successful() && isset($data['data']['order_code'])) {
                $trackingCode = $data['data']['order_code'];
                $expectedDelivery = $data['data']['expected_delivery_time'] ?? null;

                // Cập nhật vào cơ sở dữ liệu
                $order->shipping_partner = 'GHN Express';
                $order->tracking_code = $trackingCode;
                $order->ghn_order_code = $trackingCode;
                $order->expected_delivery_time = $expectedDelivery;
                $order->order_status = 'shipping';
                $order->save();

                return [
                    'success' => true,
                    'tracking_code' => $trackingCode,
                    'expected_delivery_time' => $expectedDelivery,
                    'fee' => $data['data']['total_fee'] ?? 0,
                    'message' => 'Đã tạo vận đơn GHN thành công! Mã vận đơn: ' . $trackingCode,
                ];
            }

            Log::warning('GHN createShippingOrder API returned error:', ['status' => $response->status(), 'response' => $data]);

            $errMsg = $data['code_message_value'] ?? ($data['message'] ?? 'Lỗi tạo đơn GHN');
            return [
                'success' => false,
                'message' => 'GHN thông báo: ' . $errMsg,
            ];
        } catch (\Throwable $e) {
            Log::error('GHN createShippingOrder error: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Lỗi kết nối GHN API: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * 6. Hủy vận đơn trên hệ thống Giao Hàng Nhanh (GHN)
     */
    public static function cancelOrder($orderCodes): array
    {
        $token = self::getToken();
        $shopId = self::getShopId();
        if ($token === '' || $shopId <= 0) {
            return ['success' => false, 'message' => 'Chưa cấu hình GHN_TOKEN/GHN_SHOP_ID.'];
        }

        $codes = is_array($orderCodes) ? $orderCodes : [trim((string) $orderCodes)];
        $codes = array_values(array_filter($codes));

        if (empty($codes)) {
            return ['success' => false, 'message' => 'Mã vận đơn GHN không hợp lệ.'];
        }

        try {
            $response = Http::withHeaders([
                'Token' => $token,
                'ShopId' => $shopId,
            ])->timeout(10)->post(self::getBaseUrl() . '/switch-status/cancel', [
                'order_codes' => $codes,
            ]);

            $data = $response->json();
            Log::info('GHN cancelOrder response:', ['response' => $data]);

            if ($response->successful() && ($data['code'] ?? 0) === 200) {
                return [
                    'success' => true,
                    'message' => 'Đã hủy thành công đơn hàng trên hệ thống GHN!',
                ];
            }

            return [
                'success' => false,
                'message' => $data['message'] ?? 'Không thể hủy đơn trên GHN.',
            ];
        } catch (\Throwable $e) {
            Log::error('GHN cancelOrder error: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Lỗi kết nối GHN: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * 7. Tra cứu chi tiết trạng thái vận đơn thời gian thực từ GHN
     */
    public static function getOrderDetail(string $orderCode): ?array
    {
        $token = self::getToken();
        if ($token === '' || empty($orderCode) || str_starts_with($orderCode, '#GHN')) {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'Token' => $token,
            ])->timeout(10)->post(self::getBaseUrl() . '/shipping-order/detail', [
                'order_code' => trim($orderCode),
            ]);

            if ($response->successful()) {
                return $response->json('data');
            }
        } catch (\Throwable $e) {
            Log::error("GHN getOrderDetail for {$orderCode} error: " . $e->getMessage());
        }

        return null;
    }
}
