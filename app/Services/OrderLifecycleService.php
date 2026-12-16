<?php

namespace App\Services;

use App\Exceptions\ApiBusinessException;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderLifecycleService
{
    public function __construct(
        protected OrderFormatter $formatter
    ) {
    }

    /**
     * Tra cứu chi tiết đơn hàng kèm lazy-expire quá hạn 15 phút & chống IDOR
     *
     * @return array<string, mixed>
     */
    public function getOrderForViewer(string|int $id, ?User $currentUser, ?string $sessionId, ?string $verifyKey): array
    {
        $order = Order::with('items')->where('id', $id)->orWhere('order_code', $id)->firstOrFail();

        $isThisOrderOverdue = $order->order_status === 'pending'
            && $order->payment_status === 'pending'
            && $order->expires_at !== null
            && $order->expires_at->isPast();

        if (OrderExpirationService::expireOverdueOrders($isThisOrderOverdue) > 0 && $isThisOrderOverdue) {
            $order = $order->fresh('items');
        }

        if (!$this->isOrderOwnerOrAdmin($order, $currentUser, $sessionId, $verifyKey, true)) {
            throw new ApiBusinessException('Bạn không có quyền truy cập thông tin chi tiết đơn hàng này.', 403);
        }

        return $this->formatter->formatOrder($order, true);
    }

    /**
     * Danh sách toàn bộ đơn hàng cho Admin
     *
     * @return array<int, array<string, mixed>>
     */
    public function listAllOrdersForAdmin(?User $currentUser): array
    {
        if (!$currentUser || $currentUser->role !== 'admin') {
            throw new ApiBusinessException('Forbidden: Bạn không có quyền truy cập danh sách đơn hàng toàn hệ thống.', 403);
        }

        return Order::with('items')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function (Order $order) {
                $data = $this->formatter->formatOrder($order, true);
                $data['item_count'] = $order->items->sum('quantity');
                return $data;
            })
            ->toArray();
    }

    /**
     * Cập nhật trạng thái đơn hàng (kèm hoàn kho nguyên tử khi chuyển sang cancelled, GHN/Email ngoài transaction)
     *
     * @return array<string, mixed>
     */
    public function updateStatus(string|int $id, string $newStatus, string $reason, ?User $currentUser): array
    {
        $txResult = DB::transaction(function () use ($id, $newStatus, $reason, $currentUser) {
            $order = Order::with('items')->where('id', $id)->lockForUpdate()->firstOrFail();
            $oldStatus = $order->order_status;
            $shouldCancelGhn = false;

            if ($newStatus === 'cancelled' && !in_array($oldStatus, ['cancelled', 'refund_pending', 'returned'], true)) {
                $order->cancel_reason = $reason;

                foreach ($order->items as $item) {
                    $product = Product::where('id', $item->product_id)->lockForUpdate()->first();
                    if ($product) {
                        $qtyBefore = (int) $product->stock;
                        $product->increment('stock', (int) $item->quantity);
                        $qtyAfter = $qtyBefore + (int) $item->quantity;

                        InventoryMovement::recordMovement(
                            $product->id,
                            'cancel_restock',
                            $qtyBefore,
                            (int) $item->quantity,
                            $qtyAfter,
                            $order->id,
                            $currentUser?->id,
                            $currentUser?->name ?? 'Admin',
                            "Hoàn trả tồn kho do hủy đơn hàng #{$order->order_code}. Lý do: {$order->cancel_reason}"
                        );
                    }
                }

                $shouldCancelGhn = !empty($order->tracking_code) && !str_starts_with($order->tracking_code, '#GHN');
            }

            $order->order_status = $newStatus;
            $order->save();

            return [
                'order_id' => $order->id,
                'old_status' => $oldStatus,
                'tracking_code' => $order->tracking_code,
                'cancel_reason' => $order->cancel_reason,
                'should_cancel_ghn' => $shouldCancelGhn,
            ];
        });

        // Side effects chạy NGOÀI DB::transaction
        if (!empty($txResult['should_cancel_ghn']) && !empty($txResult['tracking_code'])) {
            try {
                GHNService::cancelOrder($txResult['tracking_code']);
            } catch (\Throwable $e) {
                Log::warning('Cancel order on GHN failed: ' . $e->getMessage());
            }
        }

        $freshOrder = Order::with(['items.product'])->findOrFail($txResult['order_id']);
        if ($txResult['old_status'] !== $newStatus) {
            try {
                EmailService::sendOrderStatusUpdated($freshOrder, $newStatus, $txResult['cancel_reason']);
            } catch (\Throwable $e) {
                Log::warning('Api updateStatus order status email failed: ' . $e->getMessage());
            }
        }

        return [
            'message' => 'Cập nhật trạng thái đơn hàng thành công!',
            'order' => $this->formatter->formatOrder($freshOrder, true),
        ];
    }

    /**
     * Khách hàng thông báo đã chuyển khoản VietQR (chỉ ghi chú chờ đối soát, KHÔNG tự đổi payment_status)
     *
     * @return array<string, mixed>
     */
    public function notifyTransfer(string|int $id, ?User $currentUser): array
    {
        OrderExpirationService::expireOverdueOrders();

        if (!$currentUser) {
            throw new ApiBusinessException('Unauthorized: Vui lòng đăng nhập để thông báo chuyển khoản.', 401);
        }

        $order = Order::with('items')->where('id', $id)->orWhere('order_code', $id)->firstOrFail();

        $isAuthorized = ($currentUser->role === 'admin')
            || (!empty($order->user_id) && (int) $currentUser->id === (int) $order->user_id)
            || (strcasecmp((string) $currentUser->email, (string) $order->customer_email) === 0);

        if (!$isAuthorized) {
            throw new ApiBusinessException('Bạn không có quyền thao tác trên đơn hàng này.', 403);
        }

        if (in_array($order->order_status, ['cancelled', 'returned', 'refund_pending'], true)) {
            throw new ApiBusinessException(
                'Đơn hàng này đã bị hủy hoặc đang trong quy trình hoàn trả.',
                422,
                [
                    'message' => 'Đơn hàng này đã bị hủy hoặc đang trong quy trình hoàn trả.',
                    'order' => $this->formatter->formatOrder($order, true),
                ]
            );
        }

        if (in_array($order->payment_status, ['paid', 'completed'], true)) {
            return [
                'already_paid' => true,
                'message' => 'Đơn hàng của bạn đã được xác nhận thanh toán thành công!',
                'order' => $this->formatter->formatOrder($order, true),
            ];
        }

        DB::transaction(function () use ($order) {
            $locked = Order::where('id', $order->id)->lockForUpdate()->first();
            if (!$locked || in_array($locked->payment_status, ['paid', 'completed'], true)) {
                return;
            }

            $noticeMarker = 'Khách báo đã chuyển khoản VietQR';
            if (!str_contains((string) $locked->notes, $noticeMarker)) {
                $timestamp = now()->format('d/m/Y H:i');
                $noteEntry = "{$noticeMarker} lúc {$timestamp} (Chờ Admin/Webhook đối soát)";
                $locked->notes = $locked->notes ? ($locked->notes . ' | ' . $noteEntry) : $noteEntry;
                $locked->save();
            }
        });

        return [
            'already_paid' => false,
            'message' => 'Đã ghi nhận thông báo chuyển khoản! Đơn hàng đang chờ hệ thống hoặc Quản trị viên đối soát xác nhận thanh toán.',
            'order' => $this->formatter->formatOrder($order->fresh('items'), true),
        ];
    }

    /**
     * Admin xác nhận thanh toán thủ công (Idempotent, lockForUpdate, Email & GHN ngoài transaction)
     *
     * @return array<string, mixed>
     */
    public function confirmPayment(string|int $id, ?User $currentUser): array
    {
        $actorNote = $currentUser ? "Admin #{$currentUser->id} ({$currentUser->name})" : 'Quản trị viên Hệ thống';

        $txResult = DB::transaction(function () use ($id, $actorNote) {
            $order = Order::where('id', $id)->orWhere('order_code', $id)->lockForUpdate()->firstOrFail();

            if (
                in_array($order->order_status, ['cancelled', 'returned', 'refund_pending'], true) ||
                in_array($order->payment_status, ['refunded', 'refund_pending'], true)
            ) {
                throw new ApiBusinessException('Không thể xác nhận thanh toán cho đơn hàng đã bị hủy hoặc hoàn trả.', 422);
            }

            if (in_array($order->payment_status, ['completed', 'paid'], true)) {
                return [
                    'newly_paid' => false,
                    'payload' => [
                        'message' => 'Đơn hàng này đã được xác nhận thanh toán trước đó.',
                        'order' => $this->formatter->formatOrder($order->fresh('items'), true),
                    ],
                ];
            }

            $order->payment_status = 'completed';
            if ($order->order_status === 'pending') {
                $order->order_status = 'shipping';
            }
            $order->save();

            $gateway = in_array($order->payment_method, ['vietqr', 'bank_transfer'], true)
                ? 'vietqr'
                : ($order->payment_method ?: 'vietqr');
            $refId = 'ADM-PAY-' . ($order->order_code ?: $order->id) . '-' . time();

            PaymentTransaction::create([
                'order_id' => $order->id,
                'gateway' => $gateway,
                'gateway_order_id' => $order->order_code ?: (string) $order->id,
                'transaction_id' => $refId,
                'amount' => $order->total_amount,
                'status' => 'paid',
                'result_code' => 0,
                'message' => "Xác nhận đối soát thanh toán thủ công bởi {$actorNote}",
                'paid_at' => now(),
            ]);

            Log::info("Payment confirmed for order {$order->id} ({$order->order_code}) by {$actorNote}");

            return [
                'newly_paid' => true,
                'order_id' => $order->id,
            ];
        });

        if (empty($txResult['newly_paid'])) {
            return $txResult['payload'];
        }

        // Side effects (Email & GHN) chạy NGOÀI DB::transaction sau khi commit thành công
        $freshOrder = Order::with(['items.product'])->find($txResult['order_id']);
        if ($freshOrder) {
            try {
                EmailService::sendPaymentSuccessNotification($freshOrder);
            } catch (\Throwable $e) {
                Log::warning('Send payment success email on confirmPayment failed: ' . $e->getMessage());
            }

            if (empty($freshOrder->tracking_code)) {
                try {
                    GHNService::createShippingOrder($freshOrder);
                } catch (\Throwable $e) {
                    Log::warning('Auto GHN create on confirmPayment failed: ' . $e->getMessage());
                }
            }
        }

        $finalOrder = Order::with('items')->findOrFail($txResult['order_id']);

        return [
            'message' => 'Xác nhận thanh toán thành công! Giao dịch đã được đồng bộ và email xác nhận đã được gửi đến quý khách.',
            'order' => $this->formatter->formatOrder($finalOrder, true),
        ];
    }

    /**
     * Kiểm tra quyền sở hữu và xác định đơn hàng có cần yêu cầu thông tin ngân hàng hoàn tiền khi hủy không
     *
     * @return array{order: Order, requires_bank_info: bool}
     */
    public function prepareCancel(string|int $id, ?User $currentUser, ?string $sessionId, ?string $verifyKey): array
    {
        $orderPreview = Order::where('id', $id)->orWhere('order_code', $id)->firstOrFail();

        if (!$this->isOrderOwnerOrAdmin($orderPreview, $currentUser, $sessionId, $verifyKey, true)) {
            throw new ApiBusinessException('Bạn không có quyền thực hiện thao tác hủy đơn hàng này.', 403);
        }

        $isOnlinePaidPreview = in_array($orderPreview->payment_status, ['paid', 'completed'], true);
        $blockedPreviewStatuses = ['delivered', 'completed', 'cancelled', 'refund_pending', 'returned', 'return', 'returning', 'shipping', 'delivering'];

        return [
            'order' => $orderPreview,
            'requires_bank_info' => $isOnlinePaidPreview && !in_array($orderPreview->order_status, $blockedPreviewStatuses, true),
        ];
    }

    /**
     * Hủy đơn hàng & hoàn kho nguyên tử trong DB::transaction + lockForUpdate (chống double-restock)
     *
     * @param  array{bank_name?: ?string, bank_account_number?: ?string, bank_account_holder?: ?string}  $bankInfo
     * @return array<string, mixed>
     */
    public function cancelOrder(Order $orderPreview, string $reason, array $bankInfo, ?User $currentUser): array
    {
        $bankName = trim((string) ($bankInfo['bank_name'] ?? ''));
        $bankAccountNumber = trim((string) ($bankInfo['bank_account_number'] ?? ''));
        $bankAccountHolder = trim((string) ($bankInfo['bank_account_holder'] ?? ''));

        $txResult = DB::transaction(function () use ($orderPreview, $reason, $bankName, $bankAccountNumber, $bankAccountHolder, $currentUser) {
            $order = Order::with('items')->where('id', $orderPreview->id)->lockForUpdate()->firstOrFail();

            if (
                in_array($order->order_status, ['delivered', 'completed', 'cancelled', 'refund_pending', 'returned', 'return', 'returning'], true) ||
                in_array($order->payment_status, ['refund_pending', 'refunded'], true)
            ) {
                throw new ApiBusinessException('Đơn hàng này đã kết thúc, đã bị hủy hoặc đang trong quy trình hoàn tiền trước đó.', 400);
            }

            if (in_array($order->order_status, ['shipping', 'delivering'], true)) {
                throw new ApiBusinessException('Đơn hàng đang trong quá trình vận chuyển giao hàng, hệ thống không cho phép Hủy!', 400);
            }

            $isOnlinePaid = in_array($order->payment_status, ['paid', 'completed'], true);

            if ($isOnlinePaid && ($bankName === '' || $bankAccountNumber === '' || $bankAccountHolder === '')) {
                throw new ApiBusinessException('Đơn hàng đã thanh toán trực tuyến, vui lòng cung cấp đầy đủ thông tin tài khoản ngân hàng để nhận tiền hoàn.', 422);
            }

            // Hoàn tồn kho với lockForUpdate trên từng Product
            foreach ($order->items as $item) {
                $product = Product::where('id', $item->product_id)->lockForUpdate()->first();
                if ($product) {
                    $qtyBefore = (int) $product->stock;
                    $product->increment('stock', (int) $item->quantity);
                    $qtyAfter = $qtyBefore + (int) $item->quantity;

                    InventoryMovement::recordMovement(
                        $product->id,
                        'cancel_restock',
                        $qtyBefore,
                        (int) $item->quantity,
                        $qtyAfter,
                        $order->id,
                        $currentUser?->id,
                        $currentUser?->name ?? ($order->customer_name ?: 'Khách hàng'),
                        $isOnlinePaid
                            ? "Hoàn trả tồn kho do khách hủy đơn #{$order->order_code} (Chờ hoàn tiền). Lý do: {$reason}"
                            : "Hoàn trả tồn kho do khách hủy đơn #{$order->order_code}. Lý do: {$reason}"
                    );
                }
            }

            if ($isOnlinePaid) {
                $order->order_status = 'refund_pending';
                $order->payment_status = 'refund_pending';
                $order->bank_name = $bankName;
                $order->bank_account_number = $bankAccountNumber;
                $order->bank_account_holder = $bankAccountHolder;
                $order->cancel_reason = $reason;
                $order->notes = ($order->notes ? $order->notes . ' | ' : '') . 'Yêu cầu hoàn tiền về STK: ' . $order->bank_account_number . ' (' . $order->bank_name . ' - ' . $order->bank_account_holder . '). Lý do: ' . $reason;
                $order->save();

                PaymentTransaction::create([
                    'order_id' => $order->id,
                    'gateway' => $order->payment_method ?: 'online',
                    'amount' => $order->total_amount,
                    'status' => 'refund_pending',
                    'message' => "Khách yêu cầu hoàn tiền về STK {$order->bank_account_number} ({$order->bank_name}) - {$order->bank_account_holder}",
                ]);
            } else {
                $order->order_status = 'cancelled';
                $order->cancel_reason = $reason;
                $order->notes = ($order->notes ? $order->notes . ' | ' : '') . 'Lý do hủy: ' . $reason;
                $order->save();
            }

            return [
                'is_online_paid' => $isOnlinePaid,
                'order_id' => $order->id,
            ];
        });

        // Side effects chạy NGOÀI DB::transaction
        $order = Order::with(['items.product'])->findOrFail($txResult['order_id']);

        if ($order->tracking_code && !str_starts_with($order->tracking_code, '#GHN')) {
            try {
                GHNService::cancelOrder($order->tracking_code);
            } catch (\Throwable $e) {
                Log::warning('Cancel order on GHN failed: ' . $e->getMessage());
            }
        }

        if (!empty($txResult['is_online_paid'])) {
            try {
                EmailService::sendOrderStatusUpdated($order, 'cancelled', "Khách yêu cầu hủy đơn và hoàn tiền về STK {$order->bank_account_number} ({$order->bank_name})");
            } catch (\Throwable $e) {
                Log::warning('Send cancel order email failed: ' . $e->getMessage());
            }

            try {
                EmailService::sendAdminRefundRequestAlert($order, $reason);
            } catch (\Throwable $e) {
                Log::warning('Send admin refund request alert email failed: ' . $e->getMessage());
            }

            return [
                'message' => 'Đã tiếp nhận yêu cầu hủy đơn và hoàn tiền! Số lượng sản phẩm đã được hoàn lại kho. Ban quản trị sẽ chuyển khoản hoàn tiền vào số tài khoản của bạn trong 24h.',
                'order' => $this->formatter->formatOrder($order, true),
            ];
        }

        try {
            EmailService::sendOrderStatusUpdated($order, 'cancelled', $reason);
        } catch (\Throwable $e) {
            Log::warning('Send cancel order email failed: ' . $e->getMessage());
        }

        return [
            'message' => 'Đã hủy đơn hàng thành công! Số lượng sản phẩm đã được hoàn lại kho.',
            'order' => $this->formatter->formatOrder($order, true),
        ];
    }

    /**
     * Kiểm tra quyền sở hữu và điều kiện trạng thái trước khi tiếp nhận yêu cầu trả hàng
     */
    public function prepareReturn(string|int $id, ?User $currentUser, ?string $sessionId): Order
    {
        $order = Order::where('id', $id)->orWhere('order_code', $id)->firstOrFail();

        if (!$this->isOrderOwnerOrAdmin($order, $currentUser, $sessionId, null, false)) {
            throw new ApiBusinessException('Bạn không có quyền thực hiện thao tác trên đơn hàng này.', 403);
        }

        if (!in_array($order->order_status, ['delivered', 'completed'], true)) {
            throw new ApiBusinessException('Chỉ có thể yêu cầu trả hàng cho đơn đã nhận hàng thành công.', 400);
        }

        return $order;
    }

    /**
     * Lưu yêu cầu trả hàng & hoàn tiền (Email chạy NGOÀI transaction)
     *
     * @param  array{reason: string, bank_name: string, bank_account_number: string, bank_account_holder: string}  $data
     * @return array<string, mixed>
     */
    public function requestReturn(Order $orderPreview, array $data): array
    {
        $reason = trim($data['reason']);
        $bankName = trim($data['bank_name']);
        $bankAccountNumber = trim($data['bank_account_number']);
        $bankAccountHolder = trim($data['bank_account_holder']);

        $orderId = DB::transaction(function () use ($orderPreview, $reason, $bankName, $bankAccountNumber, $bankAccountHolder) {
            $order = Order::where('id', $orderPreview->id)->lockForUpdate()->firstOrFail();

            if (!in_array($order->order_status, ['delivered', 'completed'], true)) {
                throw new ApiBusinessException('Chỉ có thể yêu cầu trả hàng cho đơn đã nhận hàng thành công.', 400);
            }

            $order->order_status = 'refund_pending';
            $order->payment_status = 'refund_pending';
            $order->bank_name = $bankName;
            $order->bank_account_number = $bankAccountNumber;
            $order->bank_account_holder = $bankAccountHolder;
            $order->cancel_reason = '[Yêu cầu hoàn hàng] ' . $reason;
            $order->notes = ($order->notes ? $order->notes . ' | ' : '') . 'Khách yêu cầu hoàn hàng & hoàn tiền về STK: ' . $order->bank_account_number . ' (' . $order->bank_name . ' - ' . $order->bank_account_holder . '). Lý do: ' . $reason;
            $order->save();

            PaymentTransaction::create([
                'order_id' => $order->id,
                'gateway' => $order->payment_method ?: 'return_refund',
                'amount' => $order->total_amount,
                'status' => 'refund_pending',
                'message' => "Khách yêu cầu hoàn hàng & hoàn tiền về STK {$order->bank_account_number} ({$order->bank_name}) - {$order->bank_account_holder}. Lý do: {$reason}",
            ]);

            return $order->id;
        });

        // Side effects (Email) chạy NGOÀI DB::transaction
        $freshOrder = Order::with(['items.product'])->findOrFail($orderId);

        try {
            EmailService::sendAdminRefundRequestAlert($freshOrder, $reason);
        } catch (\Throwable $e) {
            Log::warning('Send admin return refund alert email failed: ' . $e->getMessage());
        }

        try {
            EmailService::sendOrderStatusUpdated($freshOrder, 'refund_pending', "Khách yêu cầu trả hàng & hoàn tiền: {$reason}");
        } catch (\Throwable $e) {
            Log::warning('Send return request status email failed: ' . $e->getMessage());
        }

        return [
            'message' => 'Đã tiếp nhận yêu cầu trả hàng & hoàn tiền! Cửa hàng sẽ liên hệ xác nhận thu hồi và hoàn tiền vào tài khoản ngân hàng của bạn.',
            'order' => $this->formatter->formatOrder($freshOrder, true),
        ];
    }

    protected function isOrderOwnerOrAdmin(Order $order, ?User $currentUser, ?string $sessionId, ?string $verifyKey, bool $allowVerifyKey): bool
    {
        if ($currentUser) {
            if ($currentUser->role === 'admin' || (int) $currentUser->id === (int) $order->user_id) {
                return true;
            }
        }

        if (empty($order->user_id) && !empty($sessionId) && $sessionId === $order->session_id) {
            return true;
        }

        if ($allowVerifyKey && $verifyKey !== null && trim($verifyKey) !== '') {
            $trimmedKey = trim($verifyKey);
            if (
                strcasecmp($trimmedKey, (string) $order->customer_email) === 0 ||
                $trimmedKey === (string) $order->customer_phone
            ) {
                return true;
            }
        }

        return false;
    }
}
