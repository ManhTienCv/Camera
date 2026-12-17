<?php

namespace App\Services;

use App\Exceptions\ApiBusinessException;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MomoPaymentFlowService
{
    public function __construct(
        protected MomoService $momoService
    ) {
    }

    /**
     * Khởi tạo giao dịch thanh toán MoMo (lần đầu)
     *
     * @return array<string, mixed>
     */
    public function createPayment(string|int $orderId, string $redirectUrl, ?User $currentUser = null, ?string $sessionId = null): array
    {
        $order = Order::where('id', $orderId)->orWhere('order_code', $orderId)->firstOrFail();
        $this->assertOrderAccess($order, $currentUser, $sessionId);

        $transaction = PaymentTransaction::create([
            'order_id' => $order->id,
            'gateway' => 'momo',
            'amount' => $order->total_amount,
            'status' => 'pending',
            'message' => 'Khởi tạo thanh toán Ví MoMo',
        ]);

        $result = $this->momoService->createPayment($order, $transaction, $redirectUrl);

        if ($result['success'] && !empty($result['payUrl'])) {
            $order->payment_method = 'momo';
            $order->save();

            return [
                'success' => true,
                'payUrl' => $result['payUrl'],
                'qrCodeUrl' => $result['qrCodeUrl'] ?? null,
                'deeplink' => $result['deeplink'] ?? null,
                'transaction_id' => $transaction->id,
                'order' => [
                    'id' => (string) $order->id,
                    'order_code' => $order->order_code,
                    'total_amount' => (float) $order->total_amount,
                ],
            ];
        }

        $message = $result['message'] ?? 'Không thể khởi tạo link thanh toán MoMo.';
        throw new ApiBusinessException($message, 400, [
            'success' => false,
            'message' => $message,
        ]);
    }

    /**
     * Thanh toán lại bằng MoMo (Pay Again) mà không tạo đơn hàng mới
     *
     * @return array<string, mixed>
     */
    public function payAgain(string|int $orderId, string $redirectUrl, ?User $currentUser = null, ?string $sessionId = null): array
    {
        $order = Order::where('id', $orderId)->orWhere('order_code', $orderId)->firstOrFail();
        $this->assertOrderAccess($order, $currentUser, $sessionId);

        if ($order->payment_status === 'completed') {
            throw new ApiBusinessException('Đơn hàng này đã được thanh toán hoàn tất trước đó.', 400, [
                'success' => false,
                'message' => 'Đơn hàng này đã được thanh toán hoàn tất trước đó.',
            ]);
        }

        if ($order->order_status === 'cancelled') {
            throw new ApiBusinessException('Đơn hàng này đã bị hủy, không thể thanh toán lại.', 400, [
                'success' => false,
                'message' => 'Đơn hàng này đã bị hủy, không thể thanh toán lại.',
            ]);
        }

        $transaction = PaymentTransaction::create([
            'order_id' => $order->id,
            'gateway' => 'momo',
            'amount' => $order->total_amount,
            'status' => 'pending',
            'message' => 'Thử thanh toán lại qua Ví MoMo',
        ]);

        $result = $this->momoService->createPayment($order, $transaction, $redirectUrl);

        if ($result['success'] && !empty($result['payUrl'])) {
            $order->payment_method = 'momo';
            $order->save();

            return [
                'success' => true,
                'payUrl' => $result['payUrl'],
                'qrCodeUrl' => $result['qrCodeUrl'] ?? null,
                'deeplink' => $result['deeplink'] ?? null,
                'order_id' => (string) $order->id,
            ];
        }

        $message = $result['message'] ?? 'Không thể khởi tạo thanh toán lại qua MoMo.';
        throw new ApiBusinessException($message, 400, [
            'success' => false,
            'message' => $message,
        ]);
    }

    /**
     * Webhook IPN nhận từ MoMo server (xác thực chữ ký, khóa dòng idempotent, chống gian lận số tiền)
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function handleIpn(array $data): array
    {
        Log::info('MoMo IPN Callback Received:', array_diff_key($data, ['signature' => true]));

        if (!$this->momoService->isValidResponse($data)) {
            Log::warning('MoMo IPN Invalid Signature!');
            throw new ApiBusinessException('Invalid signature', 400);
        }

        $orderId = $this->momoService->orderId($data);
        $gatewayOrderId = (string) ($data['orderId'] ?? '');

        $transaction = PaymentTransaction::where('gateway', 'momo')
            ->where(function ($q) use ($gatewayOrderId, $orderId) {
                $q->where('gateway_order_id', $gatewayOrderId);
                if ($orderId) {
                    $q->orWhere('order_id', $orderId);
                }
            })
            ->latest()
            ->first();

        $resolvedOrderId = $transaction?->order_id ?: $orderId;
        if (!$resolvedOrderId || !Order::where('id', $resolvedOrderId)->exists()) {
            throw new ApiBusinessException('Order not found', 404);
        }

        $txOutcome = DB::transaction(function () use ($resolvedOrderId, $transaction, $data) {
            $order = Order::where('id', $resolvedOrderId)->lockForUpdate()->first();
            if (!$order) {
                return ['status' => 'not_found'];
            }

            if (in_array($order->payment_status, ['paid', 'completed'], true)) {
                Log::info("MoMo IPN Idempotent: Đơn hàng #{$order->id} ({$order->order_code}) đã được thanh toán hoàn tất trước đó, bỏ qua xử lý lặp.");
                return ['status' => 'already_processed'];
            }

            if (
                in_array($order->order_status, ['cancelled', 'returned', 'refund_pending'], true) ||
                in_array($order->payment_status, ['refunded', 'refund_pending'], true)
            ) {
                Log::warning("MoMo IPN skipped terminal order #{$order->id} ({$order->order_status}/{$order->payment_status})");
                return ['status' => 'terminal_ignored'];
            }

            if ($this->momoService->isSuccessful($data)) {
                $ipnAmount = (int) ($data['amount'] ?? 0);
                $expectedAmount = (int) round((float) $order->total_amount);

                if (!$this->isAmountValid($ipnAmount, $expectedAmount)) {
                    Log::channel('daily')->emergency("🚨 CẢNH BÁO GIAN LẬN SỐ TIỀN MoMo: Đơn {$order->order_code} số tiền {$order->total_amount} nhưng IPN gửi về {$ipnAmount}");
                    $order->payment_status = 'tampered';
                    $order->notes = ($order->notes ? $order->notes . ' | ' : '') . "CẢNH BÁO GIAN LẬN: IPN amount {$ipnAmount} != order {$expectedAmount}";
                    $order->save();

                    if ($transaction) {
                        $transaction->update([
                            'status' => 'tampered',
                            'message' => "Gian lận số tiền: MoMo trả về {$ipnAmount} VND trong khi tổng đơn là {$expectedAmount} VND",
                            'response_payload' => $data,
                        ]);
                    }

                    return ['status' => 'tampered'];
                }

                if ($transaction) {
                    $this->momoService->markPaid($transaction, $data);
                }

                $order->payment_status = 'paid';
                $order->order_status = 'shipping';
                $order->payment_method = 'momo';
                $order->save();

                return [
                    'status' => 'paid',
                    'order_id' => $order->id,
                    'order_code' => $order->order_code,
                    'ipn_amount' => $ipnAmount,
                ];
            }

            if ($transaction) {
                $this->momoService->markFailed($transaction, $data);
            }

            $order->payment_status = 'failed';
            $order->save();
            Log::warning("MoMo Order #{$order->id} payment failed! Code: " . ($data['resultCode'] ?? -1));

            return ['status' => 'failed'];
        });

        if ($txOutcome['status'] === 'not_found') {
            throw new ApiBusinessException('Order not found', 404);
        }

        if ($txOutcome['status'] === 'tampered') {
            throw new ApiBusinessException('Invalid amount mismatch', 400);
        }

        if ($txOutcome['status'] === 'already_processed') {
            return ['message' => 'Order already processed (idempotent)'];
        }

        if ($txOutcome['status'] === 'paid') {
            // Side effects (GHN & Email) chạy NGOÀI DB::transaction
            $this->dispatchPaidSideEffectsDeferred((int) $txOutcome['order_id'], 'MoMo IPN');
            Log::info("MoMo Order #{$txOutcome['order_id']} ({$txOutcome['order_code']}) paid successfully with verified amount {$txOutcome['ipn_amount']} VND!");
        }

        return ['message' => 'IPN Processed successfully'];
    }

    /**
     * Xử lý callback khi khách thanh toán MoMo quay về Website và trả về URL chuyển hướng về Frontend
     *
     * @param  array<string, mixed>  $data
     */
    public function handleCallback(array $data, string $requestHost): string
    {
        Log::info('MoMo User Return Callback:', $data);

        $orderId = $this->momoService->orderId($data);
        $resolvedOrderId = $orderId;

        if (!$resolvedOrderId && isset($data['orderId'])) {
            $transaction = PaymentTransaction::where('gateway_order_id', $data['orderId'])->first();
            $resolvedOrderId = $transaction?->order_id;
        }

        $frontendUrl = env('FRONTEND_URL');
        if (!$frontendUrl) {
            $frontendUrl = str_contains($requestHost, 'onrender.com')
                ? 'https://camera-manhtien.vercel.app'
                : '';
        }
        $frontendUrl = rtrim((string) $frontendUrl, '/');
        $buildUrl = fn (string $path) => $frontendUrl !== '' ? "{$frontendUrl}{$path}" : $path;

        if (!$resolvedOrderId || !Order::where('id', $resolvedOrderId)->exists()) {
            return $buildUrl('/orders');
        }

        $txOutcome = DB::transaction(function () use ($resolvedOrderId, $data) {
            $order = Order::where('id', $resolvedOrderId)->lockForUpdate()->first();
            if (!$order) {
                return ['status' => 'not_found'];
            }

            if (in_array($order->payment_status, ['paid', 'completed'], true)) {
                return ['status' => 'already_paid', 'order_id' => $order->id];
            }

            if (
                in_array($order->order_status, ['cancelled', 'returned', 'refund_pending'], true) ||
                in_array($order->payment_status, ['refunded', 'refund_pending'], true)
            ) {
                return ['status' => 'failed', 'order_id' => $order->id];
            }

            if ($this->momoService->isValidResponse($data) && $this->momoService->isSuccessful($data)) {
                $ipnAmount = (int) ($data['amount'] ?? 0);
                $expectedAmount = (int) round((float) $order->total_amount);

                if (!$this->isAmountValid($ipnAmount, $expectedAmount)) {
                    Log::channel('daily')->emergency("🚨 CẢNH BÁO GIAN LẬN MoMo Callback: Đơn {$order->order_code} số tiền {$order->total_amount} != callback {$ipnAmount}");
                    $order->payment_status = 'tampered';
                    $order->save();
                    return ['status' => 'tampered', 'order_id' => $order->id];
                }

                $transaction = PaymentTransaction::where('order_id', $order->id)->latest()->first();
                if ($transaction) {
                    $this->momoService->markPaid($transaction, $data);
                }

                $order->payment_status = 'paid';
                $order->order_status = 'shipping';
                $order->save();

                return ['status' => 'newly_paid', 'order_id' => $order->id];
            }

            $transaction = PaymentTransaction::where('order_id', $order->id)->latest()->first();
            if ($transaction) {
                $this->momoService->markFailed($transaction, $data);
            }

            $order->payment_status = 'failed';
            $order->save();

            return ['status' => 'failed', 'order_id' => $order->id];
        });

        if ($txOutcome['status'] === 'not_found') {
            return $buildUrl('/orders');
        }

        if ($txOutcome['status'] === 'newly_paid') {
            // Side effects (GHN & Email) chạy NGOÀI DB::transaction
            $this->dispatchPaidSideEffectsDeferred((int) $txOutcome['order_id'], 'MoMo callback');
            return $buildUrl("/order-success?id={$txOutcome['order_id']}&momo=1");
        }

        if ($txOutcome['status'] === 'already_paid') {
            return $buildUrl("/order-success?id={$txOutcome['order_id']}&momo=1");
        }

        if ($txOutcome['status'] === 'tampered') {
            return $buildUrl("/orders?momo_tampered=1&order_id={$txOutcome['order_id']}");
        }

        return $buildUrl("/orders?momo_failed=1&order_id={$txOutcome['order_id']}");
    }

    /**
     * Kiểm tra trạng thái thanh toán đơn hàng realtime
     *
     * @return array<string, mixed>
     */
    public function checkPaymentStatus(string|int $id, ?User $currentUser = null, ?string $sessionId = null): array
    {
        $order = Order::where('id', $id)->orWhere('order_code', $id)->firstOrFail();
        $this->assertOrderAccess($order, $currentUser, $sessionId);

        return [
            'id' => (string) $order->id,
            'order_code' => $order->order_code,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'is_paid' => in_array($order->payment_status, ['paid', 'completed'], true),
            'total_amount' => (float) $order->total_amount,
        ];
    }

    /**
     * Kiểm tra quyền sở hữu đơn hàng chống IDOR đồng nhất với OrderLifecycleService:
     * - Admin, chủ đơn theo user_id hoặc trùng customer_email (không phân biệt hoa thường, khác rỗng) được phép.
     * - Đơn guest (empty user_id) chỉ cho phép khi khớp chặt X-Session-ID bằng hash_equals().
     * - User đã đăng nhập gọi nhầm đơn khác trả 403 (không xóa phiên Frontend); chưa đăng nhập trả 401.
     */
    protected function assertOrderAccess(Order $order, ?User $currentUser, ?string $sessionId): void
    {
        if ($currentUser) {
            if ($currentUser->role === 'admin') {
                return;
            }

            if (!empty($order->user_id) && (int) $currentUser->id === (int) $order->user_id) {
                return;
            }

            $userEmail = trim((string) ($currentUser->email ?? ''));
            $orderEmail = trim((string) ($order->customer_email ?? ''));
            if ($userEmail !== '' && $orderEmail !== '' && strcasecmp($userEmail, $orderEmail) === 0) {
                return;
            }

            throw new ApiBusinessException('Bạn không có quyền truy cập hoặc thao tác thanh toán trên đơn hàng này.', 403, [
                'success' => false,
                'message' => 'Bạn không có quyền truy cập hoặc thao tác thanh toán trên đơn hàng này.',
            ]);
        }

        if (empty($order->user_id)) {
            $orderSessionId = trim((string) ($order->session_id ?? ''));
            $providedSessionId = trim((string) ($sessionId ?? ''));

            if ($orderSessionId !== '' && $providedSessionId !== '' && hash_equals($orderSessionId, $providedSessionId)) {
                return;
            }

            if ($providedSessionId !== '') {
                throw new ApiBusinessException('Bạn không có quyền truy cập hoặc thao tác thanh toán trên đơn hàng này.', 403, [
                    'success' => false,
                    'message' => 'Bạn không có quyền truy cập hoặc thao tác thanh toán trên đơn hàng này.',
                ]);
            }

            throw new ApiBusinessException('Unauthorized: Vui lòng đăng nhập hoặc cung cấp phiên hợp lệ để thao tác trên đơn hàng này.', 401, [
                'success' => false,
                'message' => 'Unauthorized: Vui lòng đăng nhập hoặc cung cấp phiên hợp lệ để thao tác trên đơn hàng này.',
            ]);
        }

        throw new ApiBusinessException('Unauthorized: Vui lòng đăng nhập tài khoản sở hữu đơn hàng để tiếp tục.', 401, [
            'success' => false,
            'message' => 'Unauthorized: Vui lòng đăng nhập tài khoản sở hữu đơn hàng để tiếp tục.',
        ]);
    }

    /**
     * Giả lập thanh toán MoMo nội bộ (Khóa cứng HTTP 403 trên Production)
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function simulatePayment(array $input): array
    {
        if (app()->isProduction()) {
            throw new ApiBusinessException('Chức năng giả lập thanh toán MoMo đã bị vô hiệu hóa trên môi trường Production.', 403, [
                'success' => false,
                'message' => 'Chức năng giả lập thanh toán MoMo đã bị vô hiệu hóa trên môi trường Production.',
            ]);
        }

        $txResult = DB::transaction(function () use ($input) {
            $order = Order::with('items')
                ->where('id', $input['order_id'])
                ->orWhere('order_code', $input['order_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if (
                in_array($order->order_status, ['cancelled', 'returned', 'refund_pending'], true) ||
                in_array($order->payment_status, ['refunded', 'refund_pending'], true)
            ) {
                throw new ApiBusinessException('Không thể thanh toán cho đơn hàng đã bị hủy hoặc hoàn trả.', 422, [
                    'success' => false,
                    'message' => 'Không thể thanh toán cho đơn hàng đã bị hủy hoặc hoàn trả.',
                ]);
            }

            if (in_array($order->payment_status, ['paid', 'completed'], true)) {
                return [
                    'newly_paid_order_id' => null,
                    'payload' => [
                        'success' => true,
                        'message' => 'Đơn hàng này đã được xác nhận thanh toán trước đó.',
                        'order' => $order,
                    ],
                ];
            }

            $paymentType = (string) ($input['payment_type'] ?? 'qr');
            $typeNames = [
                'qr' => 'Ví MoMo (Quét mã QR)',
                'atm' => 'Thẻ ATM Nội Địa (Napas)',
                'intl' => 'Thẻ Quốc Tế (Visa/Mastercard)',
            ];
            $typeName = $typeNames[$paymentType] ?? 'Cổng MoMo';

            $order->payment_method = 'momo';
            $order->payment_status = 'paid';
            if ($order->order_status === 'pending') {
                $order->order_status = 'shipping';
            }
            $order->save();

            $transId = 'MOMO-SIM-' . time() . '-' . rand(1000, 9999);
            $note = "Thanh toán thành công qua {$typeName} - Cổng MoMo CameraHub";
            if (!empty($input['card_number'])) {
                $raw = preg_replace('/\s+/', '', (string) $input['card_number']);
                $masked = strlen($raw) >= 8
                    ? substr($raw, 0, 4) . ' **** **** ' . substr($raw, -4)
                    : '****';
                $note .= " [Số thẻ: {$masked}]";
            }
            if (!empty($input['bank_code'])) {
                $note .= " [Ngân hàng: {$input['bank_code']}]";
            }

            PaymentTransaction::create([
                'order_id' => $order->id,
                'gateway' => 'momo',
                'gateway_order_id' => $order->order_code ?: (string) $order->id,
                'transaction_id' => $transId,
                'amount' => $order->total_amount,
                'status' => 'paid',
                'result_code' => 0,
                'message' => $note,
                'paid_at' => now(),
            ]);

            return [
                'newly_paid_order_id' => $order->id,
                'payload' => [
                    'success' => true,
                    'message' => 'Thanh toán MoMo thành công! Đơn hàng đã chuyển sang trạng thái đang vận chuyển.',
                    'order' => $order->fresh('items'),
                ],
            ];
        });

        // Side effects (GHN & Email) chạy NGOÀI DB::transaction
        if (!empty($txResult['newly_paid_order_id'])) {
            $freshOrder = Order::with(['items.product'])->find($txResult['newly_paid_order_id']);
            if ($freshOrder) {
                if (empty($freshOrder->tracking_code)) {
                    try {
                        GHNService::createShippingOrder($freshOrder);
                    } catch (\Throwable $e) {
                        Log::warning('Auto GHN create after Momo simulation warning: ' . $e->getMessage());
                    }
                }

                try {
                    EmailService::sendPaymentSuccessNotification($freshOrder);
                } catch (\Throwable $e) {
                    Log::warning('Send payment success email on Momo simulation warning: ' . $e->getMessage());
                }
            }
        }

        return $txResult['payload'];
    }

    protected function isAmountValid(int $ipnAmount, int $expectedAmount): bool
    {
        if ($ipnAmount === $expectedAmount) {
            return true;
        }

        $isSandbox = str_contains((string) config('services.momo.endpoint', ''), 'test-payment.momo.vn');

        return $isSandbox && (
            $ipnAmount === 50000 ||
            ($expectedAmount > 50000000 && $ipnAmount === 50000000) ||
            ($expectedAmount < 1000 && $ipnAmount === 1000)
        );
    }

    protected function dispatchPaidSideEffectsDeferred(int $orderId, string $context): void
    {
        $dispatchJobs = function () use ($orderId, $context) {
            $freshOrder = Order::with(['items.product'])->find($orderId);
            if (!$freshOrder) {
                return;
            }

            if (empty($freshOrder->tracking_code)) {
                try {
                    GHNService::createShippingOrder($freshOrder);
                } catch (\Throwable $e) {
                    Log::error("Auto GHN create after {$context} error: " . $e->getMessage());
                }
            }

            try {
                EmailService::sendPaymentSuccessNotification($freshOrder);
            } catch (\Throwable $e) {
                Log::error("Send payment success email on {$context} error: " . $e->getMessage());
            }
        };

        if (function_exists('defer')) {
            defer($dispatchJobs);
        } else {
            $dispatchJobs();
        }
    }
}
