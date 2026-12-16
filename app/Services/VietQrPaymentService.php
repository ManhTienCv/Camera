<?php

namespace App\Services;

use App\Exceptions\ApiBusinessException;
use App\Models\Order;
use App\Models\PaymentTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VietQrPaymentService
{
    /**
     * Trích xuất webhook secret từ header (hỗ trợ X-Webhook-Secret, Authorization Bearer / Apikey)
     */
    public function extractWebhookSecret(?string $xWebhookSecret, ?string $authorizationHeader): string
    {
        $headerSecret = trim((string) $xWebhookSecret);
        if ($headerSecret !== '') {
            return $headerSecret;
        }

        $authHeader = trim((string) $authorizationHeader);
        if ($authHeader !== '') {
            if (preg_match('/^(?:Bearer|Apikey)\s+(.+)$/i', $authHeader, $matches)) {
                return trim($matches[1]);
            }
            return $authHeader;
        }

        return '';
    }

    /**
     * Xác thực webhook fail-closed bằng hash_equals, trích mã đơn CAM-/CAMERAHUB-/ORD-,
     * đối soát nguyên tử trong DB::transaction + lockForUpdate và đẩy GHN/Email ngoài transaction.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function handleWebhook(string $providedSecret, array $payload, ?string $clientIp = null): array
    {
        $expectedSecret = (string) config('services.vietqr.webhook_secret', '');
        if ($expectedSecret === '') {
            Log::error('VietQR Webhook rejected: VIETQR_WEBHOOK_SECRET is not configured.');
            throw new ApiBusinessException('Webhook secret chưa được cấu hình.', 401, [
                'success' => false,
                'message' => 'Webhook secret chưa được cấu hình.',
            ]);
        }

        if ($providedSecret === '' || !hash_equals($expectedSecret, $providedSecret)) {
            Log::warning('VietQR Webhook rejected: invalid webhook secret.', ['ip' => $clientIp]);
            throw new ApiBusinessException('Invalid webhook signature/secret.', 403, [
                'success' => false,
                'message' => 'Invalid webhook signature/secret.',
            ]);
        }

        Log::info('VietQR Webhook Received:', $payload);

        // Hỗ trợ cả mảng các giao dịch (chuẩn Casso) và bản ghi đơn lẻ (chuẩn SePay / custom IPN)
        $rawTransactions = !empty($payload['data']) && is_array($payload['data'])
            ? $payload['data']
            : [$payload];

        $processedCount = 0;
        $results = [];

        foreach ($rawTransactions as $tx) {
            if (!is_array($tx)) {
                continue;
            }

            $content = (string) ($tx['content'] ?? $tx['description'] ?? $tx['memo'] ?? '');
            $amount = (float) ($tx['transferAmount'] ?? $tx['amount'] ?? 0);
            $refCode = (string) ($tx['referenceCode'] ?? $tx['tid'] ?? $tx['id'] ?? ('VQR_' . time()));

            if ($content === '' || $amount <= 0) {
                continue;
            }

            $matchedOrderCode = $this->extractOrderCode($content);
            if (!$matchedOrderCode) {
                Log::warning("VietQR Webhook: Không nhận diện được mã đơn từ nội dung: {$content}");
                continue;
            }

            $txOutcome = $this->reconcileSingleTransaction($matchedOrderCode, $amount, $refCode, $tx, $content);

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
                $this->dispatchPostPaymentSideEffects((int) $txOutcome['order_id']);
            } else {
                $results[] = $txOutcome;
            }
        }

        return [
            'success' => true,
            'processed' => $processedCount,
            'details' => $results,
        ];
    }

    protected function extractOrderCode(string $content): ?string
    {
        if (preg_match('/(CAM-[A-Z0-9]+)/i', $content, $matches)) {
            return strtoupper(trim($matches[1]));
        }

        if (preg_match('/CAMERAHUB[-\s_]?([A-Za-z0-9_-]+)/i', $content, $matches)) {
            return trim($matches[1]);
        }

        if (preg_match('/ORD[-\s_]?([A-Za-z0-9_-]+)/i', $content, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $tx
     * @return array<string, mixed>
     */
    protected function reconcileSingleTransaction(string $matchedOrderCode, float $amount, string $refCode, array $tx, string $content): array
    {
        return DB::transaction(function () use ($matchedOrderCode, $amount, $refCode, $tx, $content) {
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
    }

    protected function dispatchPostPaymentSideEffects(int $orderId): void
    {
        $freshOrder = Order::with(['items.product'])->find($orderId);
        if (!$freshOrder) {
            return;
        }

        if (empty($freshOrder->tracking_code)) {
            try {
                GHNService::createShippingOrder($freshOrder);
            } catch (\Throwable $e) {
                Log::error('Auto GHN create after VietQR webhook error: ' . $e->getMessage());
            }
        }

        try {
            EmailService::sendPaymentSuccessNotification($freshOrder);
        } catch (\Throwable $e) {
            Log::error('Send payment success email on VietQR webhook error: ' . $e->getMessage());
        }
    }
}
