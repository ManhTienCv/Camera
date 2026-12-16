<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Services\MomoService;
use App\Services\GHNService;
use App\Services\EmailService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    protected MomoService $momoService;

    public function __construct(MomoService $momoService)
    {
        $this->momoService = $momoService;
    }

    /**
     * 1. Khởi tạo giao dịch thanh toán MoMo (lần đầu)
     */
    public function createMomoPayment(Request $request)
    {
        $request->validate([
            'order_id' => 'required',
            'redirect_url' => 'nullable|string',
        ]);

        $order = Order::where('id', $request->order_id)
            ->orWhere('order_code', $request->order_id)
            ->firstOrFail();

        $redirectUrl = $request->redirect_url ?: url('/payment/momo/callback');

        // Tạo bản ghi nhật ký giao dịch tài chính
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

            return response()->json([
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
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => $result['message'] ?? 'Không thể khởi tạo link thanh toán MoMo.',
        ], 400);
    }

    /**
     * 2. Thanh toán lại bằng MoMo (Pay Again - Chuẩn Lab 06 Mục 3)
     * Khi khách thanh toán thất bại hoặc hủy trên MoMo, gọi hàm này để thử lại mà không tạo đơn hàng mới!
     */
    public function payAgain(Request $request, $orderId)
    {
        $order = Order::where('id', $orderId)
            ->orWhere('order_code', $orderId)
            ->firstOrFail();

        if ($order->payment_status === 'completed') {
            return response()->json([
                'success' => false,
                'message' => 'Đơn hàng này đã được thanh toán hoàn tất trước đó.',
            ], 400);
        }

        if ($order->order_status === 'cancelled') {
            return response()->json([
                'success' => false,
                'message' => 'Đơn hàng này đã bị hủy, không thể thanh toán lại.',
            ], 400);
        }

        $redirectUrl = $request->input('redirect_url') ?: url('/payment/momo/callback');

        // Tạo bản ghi giao dịch mới cho lần thử này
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

            return response()->json([
                'success' => true,
                'payUrl' => $result['payUrl'],
                'qrCodeUrl' => $result['qrCodeUrl'] ?? null,
                'deeplink' => $result['deeplink'] ?? null,
                'order_id' => (string) $order->id,
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => $result['message'] ?? 'Không thể khởi tạo thanh toán lại qua MoMo.',
        ], 400);
    }

    /**
     * 3. Webhook IPN nhận từ MoMo server
     */
    public function handleMomoIpn(Request $request)
    {
        Log::info('MoMo IPN Callback Received:', $request->except('signature'));

        $data = $request->all();

        // 1. Kiểm tra chữ ký bảo mật IPN (Timing-safe bằng hash_equals bên MomoService)
        if (!$this->momoService->isValidResponse($data)) {
            Log::warning('MoMo IPN Invalid Signature!');
            return response()->json(['message' => 'Invalid signature'], 400);
        }

        $orderId = $this->momoService->orderId($data);
        $gatewayOrderId = $data['orderId'] ?? '';

        // Tìm transaction tương ứng
        $transaction = PaymentTransaction::where('gateway', 'momo')
            ->where(function ($q) use ($gatewayOrderId, $orderId) {
                $q->where('gateway_order_id', $gatewayOrderId);
                if ($orderId) {
                    $q->orWhere('order_id', $orderId);
                }
            })
            ->latest()
            ->first();

        $order = null;
        if ($transaction) {
            $order = Order::find($transaction->order_id);
        } elseif ($orderId) {
            $order = Order::find($orderId);
        }

        if (!$order) {
            return response()->json(['message' => 'Order not found'], 404);
        }

        // 2. IDEMPOTENCY CHECK: Nếu đơn hàng đã được ghi nhận thanh toán trước đó
        if (in_array($order->payment_status, ['paid', 'completed'])) {
            Log::info("MoMo IPN Idempotent: Đơn hàng #{$order->id} ({$order->order_code}) đã được thanh toán hoàn tất trước đó, bỏ qua xử lý lặp.");
            return response()->json(['message' => 'Order already processed (idempotent)'], 200);
        }

        if ($this->momoService->isSuccessful($data)) {
            // 3. KIỂM TRA ĐỐI SOÁT SỐ TIỀN CHỐNG GIAN LẬN (Amount Tampering Prevention)
            $ipnAmount = (int) ($data['amount'] ?? 0);
            $expectedAmount = (int) round($order->total_amount);
            $isSandbox = str_contains(config('services.momo.endpoint', ''), 'test-payment.momo.vn');
            $isSandboxAllowed = $isSandbox && ($ipnAmount === 50000 || ($expectedAmount > 50000000 && $ipnAmount === 50000000) || ($expectedAmount < 1000 && $ipnAmount === 1000));

            if ($ipnAmount !== $expectedAmount && !$isSandboxAllowed) {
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

                return response()->json(['message' => 'Invalid amount mismatch'], 400);
            }

            if ($transaction) {
                $this->momoService->markPaid($transaction, $data);
            }

            $order->payment_status = 'paid';
            $order->order_status = 'shipping'; // Duyệt sang vận chuyển
            $order->payment_method = 'momo';
            $order->save();

            // Tự động khởi tạo vận đơn GHN và gửi Email bất đồng bộ sau khi phản hồi thành công (Lab 06 Mục 3)
            $dispatchBackgroundJobs = function () use ($order) {
                if (empty($order->tracking_code)) {
                    try {
                        GHNService::createShippingOrder($order);
                    } catch (\Throwable $e) {
                        Log::error('Auto GHN create after MoMo paid error: ' . $e->getMessage());
                    }
                }

                try {
                    EmailService::sendPaymentSuccessNotification($order->fresh(['items.product']));
                } catch (\Throwable $e) {
                    Log::error('Send payment success email on MoMo IPN error: ' . $e->getMessage());
                }
            };

            if (function_exists('defer')) {
                defer($dispatchBackgroundJobs);
            } else {
                $dispatchBackgroundJobs();
            }

            Log::info("MoMo Order #{$order->id} ({$order->order_code}) paid successfully with verified amount {$ipnAmount} VND!");
        } else {
            if ($transaction) {
                $this->momoService->markFailed($transaction, $data);
            }

            $order->payment_status = 'failed';
            $order->save();
            Log::warning("MoMo Order #{$order->id} payment failed! Code: " . ($data['resultCode'] ?? -1));
        }

        return response()->json(['message' => 'IPN Processed successfully'], 200);
    }

    /**
     * 4. Callback khi khách thanh toán xong quay về Website
     */
    public function handleMomoCallback(Request $request)
    {
        $data = $request->all();
        Log::info('MoMo User Return Callback:', $data);

        $orderId = $this->momoService->orderId($data);
        $order = $orderId ? Order::find($orderId) : null;

        if (!$order && isset($data['orderId'])) {
            $transaction = PaymentTransaction::where('gateway_order_id', $data['orderId'])->first();
            if ($transaction) {
                $order = Order::find($transaction->order_id);
            }
        }

        $frontendUrl = env('FRONTEND_URL');
        if (!$frontendUrl) {
            $frontendUrl = str_contains(request()->getHost(), 'onrender.com')
                ? 'https://camera-manhtien.vercel.app'
                : '';
        }
        $frontendUrl = rtrim($frontendUrl, '/');

        if (!$order) {
            return redirect($frontendUrl ? "{$frontendUrl}/orders" : '/orders');
        }

        // Idempotency: nếu đã hoàn tất thì về trang thành công luôn
        if (in_array($order->payment_status, ['paid', 'completed'])) {
            return redirect($frontendUrl ? "{$frontendUrl}/order-success?id={$order->id}&momo=1" : "/order-success?id={$order->id}&momo=1");
        }

        if ($this->momoService->isValidResponse($data) && $this->momoService->isSuccessful($data)) {
            $ipnAmount = (int) ($data['amount'] ?? 0);
            $expectedAmount = (int) round($order->total_amount);
            $isSandbox = str_contains(config('services.momo.endpoint', ''), 'test-payment.momo.vn');
            $isSandboxAllowed = $isSandbox && ($ipnAmount === 50000 || ($expectedAmount > 50000000 && $ipnAmount === 50000000) || ($expectedAmount < 1000 && $ipnAmount === 1000));

            if ($ipnAmount !== $expectedAmount && !$isSandboxAllowed) {
                Log::channel('daily')->emergency("🚨 CẢNH BÁO GIAN LẬN MoMo Callback: Đơn {$order->order_code} số tiền {$order->total_amount} != callback {$ipnAmount}");
                $order->payment_status = 'tampered';
                $order->save();
                return redirect($frontendUrl ? "{$frontendUrl}/orders?momo_tampered=1&order_id={$order->id}" : "/orders?momo_tampered=1&order_id={$order->id}");
            }

            $transaction = PaymentTransaction::where('order_id', $order->id)->latest()->first();
            if ($transaction) {
                $this->momoService->markPaid($transaction, $data);
            }

            $order->payment_status = 'paid';
            $order->order_status = 'shipping';
            $order->save();

            // Xử lý GHN và gửi Email xác nhận ngầm để chuyển hướng người dùng ngay lập tức (< 30ms)
            $dispatchCallbackJobs = function () use ($order) {
                if (empty($order->tracking_code)) {
                    try {
                        GHNService::createShippingOrder($order);
                    } catch (\Throwable $e) {
                        Log::error('Auto GHN create after MoMo callback error: ' . $e->getMessage());
                    }
                }

                try {
                    EmailService::sendPaymentSuccessNotification($order->fresh(['items.product']));
                } catch (\Throwable $e) {
                    Log::error('Send payment success email on MoMo callback error: ' . $e->getMessage());
                }
            };

            if (function_exists('defer')) {
                defer($dispatchCallbackJobs);
            } else {
                $dispatchCallbackJobs();
            }

            return redirect($frontendUrl ? "{$frontendUrl}/order-success?id={$order->id}&momo=1" : "/order-success?id={$order->id}&momo=1");
        }

        // Trường hợp giao dịch thất bại hoặc người dùng bấm Hủy
        $transaction = PaymentTransaction::where('order_id', $order->id)->latest()->first();
        if ($transaction) {
            $this->momoService->markFailed($transaction, $data);
        }

        $order->payment_status = 'failed';
        $order->save();

        return redirect($frontendUrl ? "{$frontendUrl}/orders?momo_failed=1&order_id={$order->id}" : "/orders?momo_failed=1&order_id={$order->id}");
    }

    /**
     * Trích xuất webhook secret từ header (hỗ trợ X-Webhook-Secret, Authorization Bearer / Apikey)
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

        return '';
    }

    /**
     * 5. Webhook tiếp nhận thanh toán tự động VietQR (Tương thích Casso / SePay / VietQR Bank IPN)
     * Bắt buộc fail-closed: từ chối nếu VIETQR_WEBHOOK_SECRET chưa cấu hình hoặc không khớp.
     */
    public function handleVietqrWebhook(Request $request)
    {
        $expectedSecret = (string) config('services.vietqr.webhook_secret', '');
        if ($expectedSecret === '') {
            Log::error('VietQR Webhook rejected: VIETQR_WEBHOOK_SECRET is not configured.');
            return response()->json([
                'success' => false,
                'message' => 'Webhook secret chưa được cấu hình.',
            ], 401);
        }

        $providedSecret = $this->extractWebhookSecret($request);
        if ($providedSecret === '' || !hash_equals($expectedSecret, $providedSecret)) {
            Log::warning('VietQR Webhook rejected: invalid webhook secret.', ['ip' => $request->ip()]);
            return response()->json([
                'success' => false,
                'message' => 'Invalid webhook signature/secret.',
            ], 403);
        }

        Log::info('VietQR Webhook Received:', $request->all());

        // Hỗ trợ cả mảng các giao dịch (chuẩn Casso) và bản ghi đơn lẻ (chuẩn SePay / custom IPN)
        $rawTransactions = $request->input('data') ?: [$request->all()];
        $processedCount = 0;
        $results = [];

        foreach ($rawTransactions as $tx) {
            if (!is_array($tx)) {
                continue;
            }

            // 1. Phân tích nội dung chuyển khoản và số tiền giao dịch
            $content = (string) ($tx['content'] ?? $tx['description'] ?? $tx['memo'] ?? '');
            $amount = (float) ($tx['transferAmount'] ?? $tx['amount'] ?? 0);
            $refCode = (string) ($tx['referenceCode'] ?? $tx['tid'] ?? $tx['id'] ?? ('VQR_' . time()));

            if (empty($content) || $amount <= 0) {
                continue;
            }

            // 2. Tìm mã đơn hàng từ nội dung: CAM-{MÃ} (khớp vietqr.service.ts), CAMERAHUB-{MÃ} hoặc ORD-{MÃ}
            $matchedOrderCode = null;
            if (preg_match('/(CAM-[A-Z0-9]+)/i', $content, $matches)) {
                $matchedOrderCode = strtoupper(trim($matches[1]));
            } elseif (preg_match('/CAMERAHUB[-\s_]?([A-Za-z0-9_-]+)/i', $content, $matches)) {
                $matchedOrderCode = trim($matches[1]);
            } elseif (preg_match('/ORD[-\s_]?([A-Za-z0-9_-]+)/i', $content, $matches)) {
                $matchedOrderCode = trim($matches[1]);
            }

            if (!$matchedOrderCode) {
                Log::warning("VietQR Webhook: Không nhận diện được mã đơn từ nội dung: {$content}");
                continue;
            }

            // 3. Khóa dòng Order trong DB::transaction với lockForUpdate() để đảm bảo idempotent & chống race condition
            $txOutcome = DB::transaction(function () use ($matchedOrderCode, $amount, $refCode, $tx, $content) {
                $order = Order::where('order_code', $matchedOrderCode)
                    ->orWhere('id', $matchedOrderCode)
                    ->lockForUpdate()
                    ->first();

                if (!$order) {
                    Log::warning("VietQR Webhook: Không tìm thấy đơn hàng cho nội dung chuyển khoản: {$content}");
                    return ['status' => 'not_found'];
                }

                // Chặn webhook cập nhật các đơn đã hủy, đã hoàn hàng hoặc đã/đang hoàn tiền
                if (
                    in_array($order->order_status, ['cancelled', 'returned', 'refund_pending'], true) ||
                    in_array($order->payment_status, ['refunded', 'refund_pending'], true)
                ) {
                    Log::warning("VietQR Webhook skipped terminal order #{$order->id} ({$order->order_status}/{$order->payment_status})");
                    return [
                        'status' => 'rejected_terminal_state',
                        'order_id' => $order->id,
                        'order_code' => $order->order_code,
                    ];
                }

                // Idempotency Check: Nếu đơn hàng đã hoàn tất thanh toán trước đó
                if (in_array($order->payment_status, ['paid', 'completed'], true)) {
                    Log::info("VietQR Webhook Idempotent: Đơn #{$order->id} ({$order->order_code}) đã được ghi nhận thanh toán trước đó.");
                    return [
                        'status' => 'already_paid',
                        'order_id' => $order->id,
                    ];
                }

                // Kiểm tra số tiền nhận được so với tổng tiền đơn hàng
                $expectedAmount = (float) $order->total_amount;
                if ($amount < $expectedAmount) {
                    Log::warning("VietQR Webhook: Số tiền nhận ({$amount}) thấp hơn tổng giá trị đơn ({$expectedAmount}) cho đơn #{$order->id}");
                    $order->payment_status = 'partial_payment';
                    $order->notes = ($order->notes ? $order->notes . ' | ' : '') . "VietQR nhận thiếu: {$amount}/{$expectedAmount} VND (Ref: {$refCode})";
                    $order->save();

                    PaymentTransaction::create([
                        'order_id' => $order->id,
                        'gateway' => 'vietqr',
                        'transaction_id' => $refCode,
                        'amount' => $amount,
                        'status' => 'pending',
                        'result_code' => 1,
                        'message' => "Chuyển khoản thiếu: {$amount} / {$expectedAmount} VND",
                        'response_payload' => $tx,
                    ]);

                    return [
                        'status' => 'partial_payment',
                        'order_id' => $order->id,
                    ];
                }

                // Cập nhật thanh toán thành công
                $order->payment_method = 'vietqr';
                $order->payment_status = 'paid';
                if ($order->order_status === 'pending') {
                    $order->order_status = 'shipping';
                }
                $order->save();

                PaymentTransaction::create([
                    'order_id' => $order->id,
                    'gateway' => 'vietqr',
                    'gateway_order_id' => $order->order_code ?: (string) $order->id,
                    'transaction_id' => $refCode,
                    'amount' => $amount,
                    'status' => 'completed',
                    'result_code' => 0,
                    'message' => 'Thanh toán thành công qua chuyển khoản ngân hàng VietQR',
                    'paid_at' => now(),
                    'response_payload' => $tx,
                ]);

                return [
                    'status' => 'success',
                    'order_id' => $order->id,
                    'order_code' => $order->order_code,
                    'newly_paid' => true,
                ];
            });

            if (($txOutcome['status'] ?? '') === 'not_found') {
                continue;
            }

            if (!empty($txOutcome['newly_paid'])) {
                $processedCount++;
                $results[] = [
                    'order_id' => $txOutcome['order_id'],
                    'order_code' => $txOutcome['order_code'],
                    'status' => 'success',
                ];

                // Side effects (GHN & Email) chạy NGOÀI DB::transaction sau khi commit
                $freshOrder = Order::with(['items.product'])->find($txOutcome['order_id']);
                if ($freshOrder) {
                    try {
                        if (empty($freshOrder->tracking_code)) {
                            GHNService::createShippingOrder($freshOrder);
                        }
                    } catch (\Throwable $e) {
                        Log::error('Auto GHN create after VietQR webhook error: ' . $e->getMessage());
                    }

                    try {
                        EmailService::sendPaymentSuccessNotification($freshOrder);
                    } catch (\Throwable $e) {
                        Log::error('Send payment success email on VietQR webhook error: ' . $e->getMessage());
                    }
                }
            } else {
                $results[] = $txOutcome;
            }
        }

        return response()->json([
            'success' => true,
            'processed' => $processedCount,
            'details' => $results,
        ]);
    }

    /**
     * 6. Kiểm tra trạng thái thanh toán đơn hàng realtime (dùng cho polling ở Frontend)
     */
    public function checkPaymentStatus($id)
    {
        $order = Order::where('id', $id)
            ->orWhere('order_code', $id)
            ->firstOrFail();

        return response()->json([
            'id' => (string) $order->id,
            'order_code' => $order->order_code,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
            'is_paid' => in_array($order->payment_status, ['paid', 'completed']),
            'total_amount' => (float) $order->total_amount,
        ]);
    }

    /**
     * 7. Giả lập thanh toán MoMo nội bộ (In-App MoMo Gateway Simulation)
     * Khóa cứng trên môi trường Production (HTTP 403) để chống vượt mặt thanh toán.
     */
    public function simulateMomoPayment(Request $request)
    {
        if (app()->isProduction()) {
            return response()->json([
                'success' => false,
                'message' => 'Chức năng giả lập thanh toán MoMo đã bị vô hiệu hóa trên môi trường Production.',
            ], 403);
        }

        $request->validate([
            'order_id' => 'required',
            'payment_type' => 'nullable|string', // qr, atm, intl
            'bank_code' => 'nullable|string',
            'card_number' => 'nullable|string',
            'card_holder' => 'nullable|string',
        ]);

        $txResult = DB::transaction(function () use ($request) {
            $order = Order::with('items')->where('id', $request->order_id)
                ->orWhere('order_code', $request->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($order->order_status, ['cancelled', 'returned', 'refund_pending'], true)) {
                return [
                    'http_status' => 422,
                    'payload' => [
                        'success' => false,
                        'message' => 'Không thể thanh toán cho đơn hàng đã bị hủy hoặc hoàn trả.',
                    ],
                ];
            }

            if (in_array($order->payment_status, ['paid', 'completed'], true)) {
                return [
                    'http_status' => 200,
                    'payload' => [
                        'success' => true,
                        'message' => 'Đơn hàng này đã được xác nhận thanh toán trước đó.',
                        'order' => $order,
                    ],
                ];
            }

            $paymentType = $request->input('payment_type', 'qr');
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
            if ($request->filled('card_number')) {
                $raw = preg_replace('/\s+/', '', (string) $request->card_number);
                $masked = strlen($raw) >= 8
                    ? substr($raw, 0, 4) . ' **** **** ' . substr($raw, -4)
                    : '****';
                $note .= " [Số thẻ: {$masked}]";
            }
            if ($request->filled('bank_code')) {
                $note .= " [Ngân hàng: {$request->bank_code}]";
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
                'http_status' => 200,
                'newly_paid_order_id' => $order->id,
                'payload' => [
                    'success' => true,
                    'message' => 'Thanh toán MoMo thành công! Đơn hàng đã chuyển sang trạng thái đang vận chuyển.',
                    'order' => $order->fresh('items'),
                ],
            ];
        });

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

        return response()->json($txResult['payload'], $txResult['http_status']);
    }
}
