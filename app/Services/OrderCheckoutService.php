<?php

namespace App\Services;

use App\Exceptions\ApiBusinessException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentTransaction;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class OrderCheckoutService
{
    /**
     * Đặt hàng nguyên tử trong DB::transaction + lockForUpdate chống bán âm kho,
     * đọc chính sách vận chuyển từ StoreSetting, áp dụng Voucher, gắn expires_at 15 phút cho online,
     * và đẩy GHN/Email hoàn toàn NGOÀI transaction.
     *
     * @param  array<string, mixed>  $input
     */
    public function checkout(array $input, ?User $currentUser, string $sessionId): Order
    {
        // Lazy-expire các đơn online quá hạn 15 phút trước khi kiểm tra tồn kho
        OrderExpirationService::expireOverdueOrders();

        $orderCode = 'CAM-' . strtoupper(Str::random(8));
        $userId = $this->resolveOrderUserId($currentUser, (string) $input['customer_email']);
        $lowStockProducts = [];

        try {
            $order = DB::transaction(function () use ($input, $sessionId, $orderCode, $userId, &$lowStockProducts) {
                $totalAmount = 0.0;
                $orderItemsData = [];
                $inventoryLogs = [];

                // 1. Khóa dòng sản phẩm bằng lockForUpdate() và TRỪ KHO NGUYÊN TỬ trong cùng DB::transaction
                foreach ($input['items'] as $item) {
                    $productId = $item['product_id'] ?? null;
                    $quantity = max(1, (int) ($item['quantity'] ?? 1));

                    $product = Product::where('id', $productId)->lockForUpdate()->first();
                    if (!$product) {
                        throw new ApiBusinessException("Sản phẩm ID #{$productId} không tồn tại trên hệ thống!", 400);
                    }

                    $qtyBefore = (int) $product->stock;
                    if ($qtyBefore < $quantity) {
                        throw new ApiBusinessException("Sản phẩm \"{$product->name}\" vừa hết hàng hoặc không đủ số lượng trong kho!", 400);
                    }

                    // Atomic conditional decrement kết hợp lockForUpdate chống trừ âm kho & lệch sổ cái
                    $affected = Product::where('id', $product->id)
                        ->where('stock', '>=', $quantity)
                        ->decrement('stock', $quantity);

                    if (!$affected) {
                        throw new ApiBusinessException("Sản phẩm \"{$product->name}\" vừa hết hàng hoặc không đủ số lượng trong kho!", 400);
                    }

                    $qtyAfter = $qtyBefore - $quantity;
                    $inventoryLogs[] = [
                        'product_id' => $product->id,
                        'qty_before' => $qtyBefore,
                        'qty_change' => -$quantity,
                        'qty_after' => $qtyAfter,
                    ];

                    if ($qtyAfter <= 2) {
                        $lowStockProducts[] = [
                            'product' => $product,
                            'remaining' => $qtyAfter,
                        ];
                    }

                    $price = (float) $product->price;
                    $totalAmount += $price * $quantity;

                    $orderItemsData[] = [
                        'product_id' => $product->id,
                        'name' => $product->name,
                        'price' => $price,
                        'quantity' => $quantity,
                        'image_url' => $product->image_url ?? '',
                    ];
                }

                if (empty($orderItemsData)) {
                    throw new ApiBusinessException('Không có sản phẩm hợp lệ trong đơn hàng', 400);
                }

                // 2. Kiểm tra và áp dụng Voucher (nếu có) với lockForUpdate chống race condition
                $discountAmount = $this->applyVoucherIfPresent($input['voucher_code'] ?? null, $totalAmount);

                // 3. Đọc quy tắc vận chuyển từ DB store_settings (fallback chuẩn 1.000.000đ & 30.000đ)
                $shippingPolicy = StoreSetting::getShippingPolicy();
                $freeShippingThreshold = (float) ($shippingPolicy['freeShippingThreshold'] ?? 1000000);
                $standardShippingFee = (float) ($shippingPolicy['shippingFee'] ?? 30000);
                $shippingFee = $totalAmount >= $freeShippingThreshold ? 0.0 : $standardShippingFee;
                $finalAmount = max(0, $totalAmount - $discountAmount) + $shippingFee;

                // 4. Tạo đơn hàng Order (Gán expires_at +15 phút cho thanh toán online chờ chuyển khoản)
                $paymentMethod = (string) ($input['payment_method'] ?? 'cod');
                $isOnlinePending = in_array($paymentMethod, ['vietqr', 'bank_transfer', 'momo'], true);
                $notes = trim((string) ($input['notes'] ?? ''));

                if (!empty($input['to_district_id']) && !empty($input['to_ward_code'])) {
                    $ghnMeta = '[GHN_DEST:' . (int) $input['to_district_id'] . ':' . trim((string) $input['to_ward_code']) . ']';
                    $notes = $notes !== '' ? ($notes . ' ' . $ghnMeta) : $ghnMeta;
                }

                $orderAttributes = [
                    'order_code' => $orderCode,
                    'session_id' => $sessionId,
                    'user_id' => $userId,
                    'customer_name' => $input['customer_name'],
                    'customer_email' => $input['customer_email'],
                    'customer_phone' => $input['customer_phone'],
                    'shipping_address' => $input['shipping_address'],
                    'city' => $input['city'],
                    'payment_method' => $paymentMethod,
                    'payment_status' => 'pending',
                    'total_amount' => $finalAmount,
                    'shipping_fee' => $shippingFee,
                    'discount_amount' => $discountAmount,
                    'order_status' => 'pending',
                    'notes' => $notes,
                ];

                if (Schema::hasColumn('orders', 'expires_at')) {
                    $orderAttributes['expires_at'] = $isOnlinePending ? now()->addMinutes(15) : null;
                }

                $newOrder = Order::create($orderAttributes);

                // 5. Tạo các chi tiết đơn hàng OrderItem
                foreach ($orderItemsData as $itemData) {
                    OrderItem::create([
                        'order_id' => $newOrder->id,
                        'product_id' => $itemData['product_id'],
                        'name' => $itemData['name'],
                        'price' => $itemData['price'],
                        'quantity' => $itemData['quantity'],
                        'image_url' => $itemData['image_url'],
                    ]);
                }

                // 6. Ghi nhận sổ cái biến động kho bất biến (Immutable Inventory Ledger)
                foreach ($inventoryLogs as $log) {
                    InventoryMovement::recordMovement(
                        $log['product_id'],
                        'purchase',
                        $log['qty_before'],
                        $log['qty_change'],
                        $log['qty_after'],
                        $newOrder->id,
                        $userId,
                        (string) $input['customer_name'],
                        "Khách đặt đơn hàng mới #{$newOrder->order_code}"
                    );
                }

                // 7. Xóa giỏ hàng sau khi tạo đơn thành công
                $cart = Cart::where('session_id', $sessionId)->first();
                if ($cart) {
                    CartItem::where('cart_id', $cart->id)->delete();
                }

                // 8. Ghi nhận nhật ký tài chính PaymentTransaction
                PaymentTransaction::create([
                    'order_id' => $newOrder->id,
                    'gateway' => $paymentMethod,
                    'amount' => $newOrder->total_amount,
                    'status' => 'pending',
                    'message' => $paymentMethod === 'cod' ? 'Thanh toán khi nhận hàng (COD)' : 'Khởi tạo thanh toán trực tuyến',
                ]);

                return $newOrder;
            });
        } catch (ApiBusinessException $e) {
            Log::error('Order creation failed: ' . $e->getMessage());
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Order creation failed: ' . $e->getMessage());
            throw new ApiBusinessException($e->getMessage(), 400);
        }

        // Sau khi commit transaction thành công: mọi side-effect ngoài (GHN & Email) chạy NGOÀI DB::transaction
        $this->dispatchPostCheckoutSideEffects($order, $lowStockProducts);

        return $order->fresh('items');
    }

    protected function resolveOrderUserId(?User $currentUser, string $customerEmail): ?int
    {
        if ($currentUser) {
            return $currentUser->id;
        }

        $userByEmail = User::where('email', strtolower(trim($customerEmail)))->first();

        return $userByEmail?->id;
    }

    protected function applyVoucherIfPresent(?string $rawVoucherCode, float $totalAmount): float
    {
        $voucherCode = $rawVoucherCode !== null && trim($rawVoucherCode) !== ''
            ? strtoupper(trim($rawVoucherCode))
            : null;

        if (!$voucherCode) {
            return 0.0;
        }

        $voucher = Voucher::where('code', $voucherCode)->lockForUpdate()->first();
        if (!$voucher) {
            throw new ApiBusinessException("Mã ưu đãi \"{$voucherCode}\" không tồn tại hoặc đã hết hạn.", 400);
        }

        $check = $voucher->isValid($totalAmount);
        if (!$check['valid']) {
            throw new ApiBusinessException($check['message'], 400);
        }

        // Atomic conditional increment để chống Race Condition khi nhiều người mua cùng lúc
        $affected = Voucher::where('id', $voucher->id)
            ->where(function ($q) {
                $q->where('usage_limit', 0)
                    ->orWhereColumn('used_count', '<', 'usage_limit');
            })
            ->increment('used_count');

        if (!$affected) {
            throw new ApiBusinessException("Mã ưu đãi \"{$voucher->code}\" vừa hết lượt sử dụng.", 400);
        }

        return (float) $voucher->calculateDiscount($totalAmount);
    }

    /**
     * @param  array<int, array{product: Product, remaining: int}>  $lowStockProducts
     */
    protected function dispatchPostCheckoutSideEffects(Order $order, array $lowStockProducts): void
    {
        if ($order->payment_method === 'cod') {
            try {
                GHNService::createShippingOrder($order);
            } catch (\Throwable $e) {
                Log::warning('Auto GHN create on COD order failed: ' . $e->getMessage());
            }
        }

        $orderWithItems = $order->fresh(['items.product']);

        try {
            EmailService::sendOrderConfirmation($orderWithItems);
        } catch (\Throwable $e) {
            Log::warning('Send order confirmation email failed: ' . $e->getMessage());
        }

        try {
            EmailService::sendAdminNewOrderAlert($orderWithItems);
        } catch (\Throwable $e) {
            Log::warning('Send admin new order alert email failed: ' . $e->getMessage());
        }

        foreach ($lowStockProducts as $lowStock) {
            try {
                EmailService::sendAdminLowStockAlert($lowStock['product'], $lowStock['remaining']);
            } catch (\Throwable $e) {
                Log::warning('Send admin low stock alert email failed: ' . $e->getMessage());
            }
        }
    }
}
