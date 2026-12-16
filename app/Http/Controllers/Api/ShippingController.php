<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Services\GHNService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ShippingController extends Controller
{
    /**
     * Lấy danh sách Tỉnh/Thành phố từ GHN
     */
    public function getProvinces()
    {
        $provinces = GHNService::getProvinces();
        return response()->json($provinces);
    }

    /**
     * Lấy danh sách Quận/Huyện
     */
    public function getDistricts($provinceId)
    {
        $districts = GHNService::getDistricts((int) $provinceId);
        return response()->json($districts);
    }

    /**
     * Lấy danh sách Phường/Xã
     */
    public function getWards($districtId)
    {
        $wards = GHNService::getWards((int) $districtId);
        return response()->json($wards);
    }

    /**
     * Tính phí giao hàng nhanh GHN
     */
    public function calculateFee(Request $request)
    {
        $request->validate([
            'district_id' => 'required|integer',
            'ward_code' => 'required|string',
            'insurance_value' => 'nullable|numeric',
        ]);

        $districtId = (int) $request->district_id;
        $wardCode = (string) $request->ward_code;
        $insuranceValue = (int) ($request->insurance_value ?? 0);

        $result = GHNService::calculateFee($districtId, $wardCode, 1000, $insuranceValue);

        return response()->json($result);
    }

    /**
     * Admin tạo vận đơn Giao Hàng Nhanh
     */
    public function createGhnOrder(Request $request, $orderId)
    {
        $order = Order::with('items')
            ->where('id', $orderId)
            ->orWhere('order_code', $orderId)
            ->firstOrFail();

        $result = GHNService::createShippingOrder($order);

        return response()->json([
            'success' => $result['success'] ?? true,
            'message' => $result['message'] ?? 'Đã tạo vận đơn GHN thành công!',
            'tracking_code' => $result['tracking_code'] ?? null,
            'expected_delivery_time' => $result['expected_delivery_time'] ?? null,
            'order' => [
                'id' => (string) $order->id,
                'order_code' => $order->order_code,
                'status' => $order->order_status,
                'shipping_partner' => $order->shipping_partner,
                'tracking_code' => $order->tracking_code,
            ],
        ]);
    }

    /**
     * Trích xuất webhook secret từ header (hỗ trợ X-Webhook-Secret, Authorization Bearer/Apikey, Token)
     */
    protected function extractWebhookSecret(Request $request): string
    {
        $headerSecret = trim((string) $request->header('X-Webhook-Secret', ''));
        if ($headerSecret !== '') {
            return $headerSecret;
        }

        $authHeader = trim((string) $request->header('Authorization', ''));
        if ($authHeader !== '') {
            if (preg_match('/^(?:Bearer|Apikey)\s+(.+)$/i', $authHeader, $matches)) {
                return trim($matches[1]);
            }
            return $authHeader;
        }

        return trim((string) $request->header('Token', ''));
    }

    /**
     * Chuẩn hóa dữ liệu đơn hàng tối thiểu, tránh lộ PII nhạy cảm khi sync vận đơn
     */
    protected function formatSafeOrder(Order $order): array
    {
        return [
            'id' => (string) $order->id,
            'order_code' => $order->order_code,
            'status' => $order->order_status,
            'payment_status' => $order->payment_status,
            'shipping_partner' => $order->shipping_partner,
            'tracking_code' => $order->tracking_code,
            'expected_delivery_time' => $order->expected_delivery_time,
        ];
    }

    /**
     * Đồng bộ trạng thái đơn hàng thời gian thực từ GHN (Chỉ chủ đơn hoặc Admin)
     */
    public function syncGhnOrder(Request $request, $orderId)
    {
        $currentUser = $request->user();
        if (!$currentUser) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Vui lòng đăng nhập để đồng bộ vận đơn.',
            ], 401);
        }

        $order = Order::with('items')
            ->where('id', $orderId)
            ->orWhere('order_code', $orderId)
            ->firstOrFail();

        $isOwner = !empty($order->user_id) && (int) $order->user_id === (int) $currentUser->id;
        if ($currentUser->role !== 'admin' && !$isOwner) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Bạn không có quyền đồng bộ vận đơn của đơn hàng này.',
            ], 403);
        }

        if (empty($order->tracking_code) || str_starts_with($order->tracking_code, '#GHN')) {
            return response()->json([
                'success' => false,
                'message' => 'Đơn hàng này chưa có mã vận đơn thực tế trên GHN để đồng bộ.',
                'order' => $this->formatSafeOrder($order),
            ]);
        }

        $detail = GHNService::getOrderDetail($order->tracking_code);
        if (!$detail) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy thông tin vận đơn trên hệ thống GHN.',
                'order' => $this->formatSafeOrder($order),
            ]);
        }

        $ghnStatus = strtolower($detail['status'] ?? '');

        $updated = DB::transaction(function () use ($order, $ghnStatus) {
            $lockedOrder = Order::with('items')->where('id', $order->id)->lockForUpdate()->first();
            if (!$lockedOrder) {
                return false;
            }

            $terminalStatuses = ['cancelled', 'returned', 'refund_pending'];
            if (in_array($lockedOrder->order_status, $terminalStatuses, true) || in_array($lockedOrder->payment_status, ['refunded', 'refund_pending'], true)) {
                return false;
            }

            // Nếu GHN báo đã hủy
            if (in_array($ghnStatus, ['cancel', 'cancelled'], true)) {
                foreach ($lockedOrder->items as $item) {
                    $prod = Product::where('id', $item->product_id)->lockForUpdate()->first();
                    if ($prod) {
                        $prod->increment('stock', $item->quantity);
                    }
                }
                $lockedOrder->order_status = 'cancelled';
                $lockedOrder->cancel_reason = 'Đồng bộ từ GHN: Đơn hàng đã bị hủy trên hệ thống vận chuyển.';
                $lockedOrder->save();
                return true;
            }

            if (in_array($ghnStatus, ['delivered', 'finish'], true) && $lockedOrder->order_status !== 'delivered') {
                $lockedOrder->order_status = 'delivered';
                $lockedOrder->payment_status = 'completed';
                $lockedOrder->save();
                return true;
            }

            return false;
        });

        return response()->json([
            'success' => true,
            'message' => $updated ? 'Đã đồng bộ trạng thái mới từ GHN!' : 'Trạng thái đơn hàng đang khớp với GHN (' . ($detail['status'] ?? 'N/A') . ').',
            'ghn_status' => $detail['status'] ?? null,
            'order' => $this->formatSafeOrder($order->fresh()),
        ]);
    }

    /**
     * Webhook nhận thông báo tự động từ GHN khi trạng thái vận chuyển thay đổi (Fail-closed secret verification)
     */
    public function handleGhnWebhook(Request $request)
    {
        $expectedSecret = (string) config('services.ghn.webhook_secret', '');
        if ($expectedSecret === '') {
            Log::error('GHN Webhook rejected: GHN_WEBHOOK_SECRET is not configured.');
            return response()->json(['code' => 401, 'message' => 'Webhook secret chưa được cấu hình.'], 401);
        }

        $providedSecret = $this->extractWebhookSecret($request);
        if ($providedSecret === '' || !hash_equals($expectedSecret, $providedSecret)) {
            Log::warning('GHN Webhook rejected: invalid webhook secret.', ['ip' => $request->ip()]);
            return response()->json(['code' => 403, 'message' => 'Invalid webhook signature/secret.'], 403);
        }

        Log::info('GHN Webhook Received:', $request->all());

        $orderCode = $request->input('OrderCode') ?: $request->input('order_code');
        $status = strtolower((string) ($request->input('Status') ?: $request->input('status') ?: ''));

        if ($orderCode) {
            DB::transaction(function () use ($orderCode, $status) {
                $order = Order::with('items')->where('tracking_code', $orderCode)->lockForUpdate()->first();
                if (!$order) {
                    return;
                }

                // Chặn webhook ghi đè đơn đã hủy / hoàn hàng / đã hoàn tiền
                if (
                    in_array($order->order_status, ['cancelled', 'returned', 'refund_pending'], true) ||
                    in_array($order->payment_status, ['refunded', 'refund_pending'], true)
                ) {
                    Log::info("GHN Webhook skipped terminal order #{$order->id} ({$order->order_status}/{$order->payment_status}).");
                    return;
                }

                if (in_array($status, ['cancel', 'cancelled'], true)) {
                    foreach ($order->items as $item) {
                        $prod = Product::where('id', $item->product_id)->lockForUpdate()->first();
                        if ($prod) {
                            $prod->increment('stock', $item->quantity);
                        }
                    }
                    $order->order_status = 'cancelled';
                    $order->cancel_reason = 'GHN Webhook: Đã hủy trên hệ thống GHN';
                    $order->save();
                } elseif (in_array($status, ['delivered', 'finish'], true) && $order->order_status !== 'delivered') {
                    $order->order_status = 'delivered';
                    $order->payment_status = 'completed';
                    $order->save();
                }
            });
        }

        return response()->json(['code' => 200, 'message' => 'success']);
    }
}
