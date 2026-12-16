<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class OrderExpirationService
{
    private const COOLDOWN_CACHE_KEY = 'camerahub_orders_lazy_expire_cooldown';
    private const COOLDOWN_SECONDS = 45;

    /**
     * Tự động hủy các đơn hàng online (VietQR/MoMo) quá hạn thanh toán 15 phút và hoàn trả tồn kho nguyên tử.
     * - Khi $force = false (lazy-expire từ HTTP request): giới hạn tối đa 1 lần mỗi 45 giây qua Cache cooldown.
     * - Khi $force = true (Artisan scheduler/CLI): chạy ngay lập tức.
     * - Bọc DB::transaction() + lockForUpdate() trên từng Order & Product, tuyệt đối chống hoàn kho 2 lần.
     */
    public static function expireOverdueOrders(bool $force = false): int
    {
        try {
            if (!$force && !Cache::add(self::COOLDOWN_CACHE_KEY, true, self::COOLDOWN_SECONDS)) {
                return 0;
            }

            if (!Schema::hasTable('orders') || !Schema::hasColumn('orders', 'expires_at')) {
                return 0;
            }

            $overdueIds = Order::where('payment_status', 'pending')
                ->where('order_status', 'pending')
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', now())
                ->orderBy('id')
                ->limit(50)
                ->pluck('id');

            if ($overdueIds->isEmpty()) {
                return 0;
            }

            $expiredCount = 0;

            foreach ($overdueIds as $orderId) {
                $didExpire = DB::transaction(function () use ($orderId) {
                    $order = Order::with('items')
                        ->where('id', $orderId)
                        ->lockForUpdate()
                        ->first();

                    if (!$order) {
                        return false;
                    }

                    // Kiểm tra lại điều kiện sau khi đã khóa dòng (tuyệt đối chống hoàn kho 2 lần)
                    if (
                        $order->payment_status !== 'pending' ||
                        $order->order_status !== 'pending' ||
                        $order->expires_at === null ||
                        $order->expires_at->isFuture()
                    ) {
                        return false;
                    }

                    foreach ($order->items as $item) {
                        $product = Product::where('id', $item->product_id)
                            ->lockForUpdate()
                            ->first();

                        if ($product) {
                            $qtyBefore = (int) $product->stock;
                            $qtyAdded = (int) $item->quantity;
                            $product->increment('stock', $qtyAdded);
                            $qtyAfter = $qtyBefore + $qtyAdded;

                            InventoryMovement::recordMovement(
                                $product->id,
                                'cancel_restock',
                                $qtyBefore,
                                $qtyAdded,
                                $qtyAfter,
                                $order->id,
                                null,
                                'Hệ thống tự động (Quá hạn 15 phút)',
                                "Hoàn trả tồn kho tự động do đơn #{$order->order_code} quá hạn thanh toán 15 phút."
                            );
                        }
                    }

                    $reason = 'Đơn hàng tự động hủy do quá hạn thanh toán 15 phút.';
                    $order->order_status = 'cancelled';
                    $order->payment_status = 'cancelled';
                    $order->cancel_reason = $reason;
                    $order->notes = ($order->notes ? $order->notes . ' | ' : '') . $reason;
                    $order->save();

                    return true;
                });

                if ($didExpire) {
                    $expiredCount++;
                }
            }

            if ($expiredCount > 0) {
                Cache::forget('products_featured_featured');
                Cache::forget('products_featured_new');
                Cache::forget('products_bestsellers_8');
                Log::info("OrderExpirationService: Auto-expired {$expiredCount} overdue unpaid orders and restocked inventory.");
            }

            return $expiredCount;
        } catch (\Throwable $e) {
            Log::warning('OrderExpirationService::expireOverdueOrders error: ' . $e->getMessage());
            return 0;
        }
    }
}
