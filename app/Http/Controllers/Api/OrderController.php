<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\User;
use App\Models\PaymentTransaction;
use App\Models\StoreSetting;
use App\Services\EmailService;
use App\Services\GHNService;
use App\Services\OrderExpirationService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class OrderController extends Controller
{
    /**
     * Xác định người dùng đang thực hiện request (Bearer Token hoặc Session)
     */
    protected function resolveCurrentUser(Request $request): ?User
    {
        if (Auth::check()) {
            return Auth::user();
        }

        $authHeader = $request->header('Authorization');
        if ($authHeader && Str::startsWith($authHeader, 'Bearer ')) {
            $token = Str::substr($authHeader, 7);
            return User::resolveByToken($token);
        }

        return null;
    }

    /**
     * Che mờ tên khách hàng (Nguyễn Văn Nam -> Nguyễn *** Nam)
     */
    protected function maskName(?string $name): string
    {
        if (empty($name)) return 'Khách hàng';
        $parts = preg_split('/\s+/', trim($name));
        if (count($parts) <= 1) {
            $len = mb_strlen($name);
            if ($len <= 2) return mb_substr($name, 0, 1) . '*';
            return mb_substr($name, 0, 1) . '***' . mb_substr($name, -1);
        }
        $first = array_shift($parts);
        $last = array_pop($parts);
        return $first . ' *** ' . $last;
    }

    /**
     * Che mờ số điện thoại (0912345678 -> 091****678)
     */
    protected function maskPhone(?string $phone): string
    {
        if (empty($phone)) return '09******';
        $cleaned = preg_replace('/[^\d+]/', '', $phone);
        $len = strlen($cleaned);
        if ($len < 6) return substr($cleaned, 0, 2) . '****';
        return substr($cleaned, 0, 3) . '****' . substr($cleaned, -3);
    }

    /**
     * Che mờ email (customer@gmail.com -> cu***@gmail.com)
     */
    protected function maskEmail(?string $email): string
    {
        if (empty($email) || !str_contains($email, '@')) return '***@***.com';
        [$local, $domain] = explode('@', $email, 2);
        $maskedLocal = strlen($local) <= 2 ? substr($local, 0, 1) . '***' : substr($local, 0, 2) . '***';
        return $maskedLocal . '@' . $domain;
    }

    /**
     * Định dạng dữ liệu đơn hàng (áp dụng kiểm tra quyền sở hữu & PII Masking)
     */
    protected function formatOrder(Order $order, bool $isAuthorized = true): array
    {
        return [
            'id' => (string) $order->id,
            'order_code' => $order->order_code,
            'session_id' => $isAuthorized ? $order->session_id : null,
            'customer_name' => $isAuthorized ? $order->customer_name : $this->maskName($order->customer_name),
            'customer_email' => $isAuthorized ? $order->customer_email : $this->maskEmail($order->customer_email),
            'customer_phone' => $isAuthorized ? $order->customer_phone : $this->maskPhone($order->customer_phone),
            'shipping_address' => $isAuthorized ? $order->shipping_address : ('*** ' . ($order->city ?: 'Việt Nam')),
            'city' => $order->city,
            'payment_method' => $order->payment_method ?? 'cod',
            'payment_status' => $order->payment_status ?? 'pending',
            'total_amount' => (float) $order->total_amount,
            'shipping_fee' => (float) ($order->shipping_fee ?? 0),
            'discount_amount' => (float) ($order->discount_amount ?? 0),
            'shipping_partner' => $order->shipping_partner ?? 'GHN Express',
            'tracking_code' => $order->tracking_code ?? null,
            'ghn_order_code' => $order->ghn_order_code ?? null,
            'expected_delivery_time' => $order->expected_delivery_time ?? null,
            'status' => $order->order_status,
            'order_status' => $order->order_status,
            'expires_at' => $order->expires_at ? $order->expires_at->toISOString() : null,
            'cancel_reason' => $order->cancel_reason ?? null,
            'bank_name' => $isAuthorized ? $order->bank_name : null,
            'bank_account_number' => $isAuthorized ? $order->bank_account_number : null,
            'bank_account_holder' => $isAuthorized ? $order->bank_account_holder : null,
            'refund_ref_code' => $isAuthorized ? $order->refund_ref_code : null,
            'refunded_at' => $isAuthorized && $order->refunded_at ? $order->refunded_at->toISOString() : null,
            'notes' => $isAuthorized ? ($order->notes ?? '') : '',
            'created_at' => $order->created_at ? $order->created_at->toISOString() : now()->toISOString(),
            'items' => $order->items->map(function ($i) {
                return [
                    'product_id' => (string) $i->product_id,
                    'name' => $i->name,
                    'price' => (float) $i->price,
                    'quantity' => (int) $i->quantity,
                    'image_url' => $i->image_url ?? '',
                ];
            })->toArray(),
        ];
    }

    /**
     * MỤC TIÊU 1: CHỐNG BÁN ÂM TỒN KHO (RACE CONDITION) TRONG DB::TRANSACTION
     */
    public function store(Request $request)
    {
        // Lazy-expire các đơn online quá hạn 15 phút trước khi kiểm tra tồn kho
        OrderExpirationService::expireOverdueOrders();

        $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_email' => 'required|email|max:255',
            'customer_phone' => 'required|string|max:20',
            'shipping_address' => 'required|string|max:500',
            'city' => 'required|string|max:100',
            'payment_method' => 'nullable|string',
            'to_district_id' => 'nullable|integer|min:1',
            'to_ward_code' => 'nullable|string|max:50',
            'items' => 'required|array|min:1',
        ]);

        $sessionId = $request->header('X-Session-ID') ?: $request->input('session_id') ?: 'guest_session';
        $orderCode = 'CAM-' . strtoupper(Str::random(8));

        // Xác định user_id
        $currentUser = $this->resolveCurrentUser($request);
        $userId = $currentUser ? $currentUser->id : null;
        if (!$userId) {
            $userByEmail = User::where('email', strtolower(trim($request->customer_email)))->first();
            if ($userByEmail) {
                $userId = $userByEmail->id;
            }
        }

        $lowStockProducts = [];

        try {
            $order = DB::transaction(function () use ($request, $sessionId, $orderCode, $userId, &$lowStockProducts) {
                $totalAmount = 0;
                $orderItemsData = [];
                $inventoryLogs = [];

                // 1. Khóa dòng sản phẩm bằng lockForUpdate() và TRỪ KHO NGUYÊN TỬ trong cùng DB::transaction
                foreach ($request->items as $item) {
                    $productId = $item['product_id'] ?? null;
                    $quantity = max(1, (int) ($item['quantity'] ?? 1));

                    $product = Product::where('id', $productId)->lockForUpdate()->first();
                    if (!$product) {
                        throw new \Exception("Sản phẩm ID #{$productId} không tồn tại trên hệ thống!");
                    }

                    $qtyBefore = (int) $product->stock;
                    if ($qtyBefore < $quantity) {
                        throw new \Exception("Sản phẩm \"{$product->name}\" vừa hết hàng hoặc không đủ số lượng trong kho!");
                    }

                    // Atomic conditional decrement kết hợp lockForUpdate chống trừ âm kho & lệch sổ cái
                    $affected = Product::where('id', $product->id)
                        ->where('stock', '>=', $quantity)
                        ->decrement('stock', $quantity);

                    if (!$affected) {
                        throw new \Exception("Sản phẩm \"{$product->name}\" vừa hết hàng hoặc không đủ số lượng trong kho!");
                    }

                    $qtyAfter = $qtyBefore - $quantity;
                    $inventoryLogs[] = [
                        'product_id' => $product->id,
                        'qty_before' => $qtyBefore,
                        'qty_change' => -$quantity,
                        'qty_after' => $qtyAfter,
                    ];

                    // Lưu danh sách sản phẩm chạm ngưỡng tồn kho thấp (<= 2 chiếc)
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
                    throw new \Exception('Không có sản phẩm hợp lệ trong đơn hàng');
                }

                // 2. Kiểm tra và áp dụng Voucher (nếu có) với lockForUpdate chống race condition
                $discountAmount = 0;
                $voucherCode = $request->filled('voucher_code') ? strtoupper(trim($request->voucher_code)) : null;
                if ($voucherCode) {
                    $voucher = \App\Models\Voucher::where('code', $voucherCode)->lockForUpdate()->first();
                    if ($voucher) {
                        $check = $voucher->isValid($totalAmount);
                        if (!$check['valid']) {
                            throw new \Exception($check['message']);
                        }

                        // Atomic conditional increment để chống Race Condition khi nhiều người mua cùng lúc
                        $affected = \App\Models\Voucher::where('id', $voucher->id)
                            ->where(function ($q) {
                                $q->where('usage_limit', 0)
                                  ->orWhereColumn('used_count', '<', 'usage_limit');
                            })
                            ->increment('used_count');

                        if (!$affected) {
                            throw new \Exception("Mã ưu đãi \"{$voucher->code}\" vừa hết lượt sử dụng.");
                        }

                        $discountAmount = $voucher->calculateDiscount($totalAmount);
                    } else {
                        throw new \Exception("Mã ưu đãi \"{$voucherCode}\" không tồn tại hoặc đã hết hạn.");
                    }
                }

                // Đọc quy tắc vận chuyển từ DB store_settings (fallback chuẩn 1.000.000đ & 30.000đ)
                $shippingPolicy = StoreSetting::getShippingPolicy();
                $freeShippingThreshold = (float) ($shippingPolicy['freeShippingThreshold'] ?? 1000000);
                $standardShippingFee = (float) ($shippingPolicy['shippingFee'] ?? 30000);
                $shippingFee = $totalAmount >= $freeShippingThreshold ? 0 : $standardShippingFee;
                $finalAmount = max(0, $totalAmount - $discountAmount) + $shippingFee;

                // 3. Tạo đơn hàng Order (Gán expires_at +15 phút cho thanh toán online chờ chuyển khoản)
                $paymentMethod = $request->input('payment_method', 'cod');
                $isOnlinePending = in_array($paymentMethod, ['vietqr', 'bank_transfer', 'momo'], true);
                $notes = trim((string) $request->input('notes', ''));
                if ($request->filled('to_district_id') && $request->filled('to_ward_code')) {
                    $ghnMeta = '[GHN_DEST:' . (int) $request->to_district_id . ':' . trim((string) $request->to_ward_code) . ']';
                    $notes = $notes !== '' ? ($notes . ' ' . $ghnMeta) : $ghnMeta;
                }

                $orderAttributes = [
                    'order_code' => $orderCode,
                    'session_id' => $sessionId,
                    'user_id' => $userId,
                    'customer_name' => $request->customer_name,
                    'customer_email' => $request->customer_email,
                    'customer_phone' => $request->customer_phone,
                    'shipping_address' => $request->shipping_address,
                    'city' => $request->city,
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

                // 3. Tạo các chi tiết đơn hàng OrderItem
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

                // Ghi nhận sổ cái biến động kho bất biến (Immutable Inventory Ledger)
                foreach ($inventoryLogs as $log) {
                    \App\Models\InventoryMovement::recordMovement(
                        $log['product_id'],
                        'purchase',
                        $log['qty_before'],
                        $log['qty_change'],
                        $log['qty_after'],
                        $newOrder->id,
                        $userId,
                        $request->customer_name,
                        "Khách đặt đơn hàng mới #{$newOrder->order_code}"
                    );
                }

                // 4. Xóa giỏ hàng sau khi tạo đơn thành công
                $cart = Cart::where('session_id', $sessionId)->first();
                if ($cart) {
                    CartItem::where('cart_id', $cart->id)->delete();
                }

                // 5. Ghi nhận nhật ký tài chính PaymentTransaction
                PaymentTransaction::create([
                    'order_id' => $newOrder->id,
                    'gateway' => $paymentMethod,
                    'amount' => $newOrder->total_amount,
                    'status' => 'pending',
                    'message' => $paymentMethod === 'cod' ? 'Thanh toán khi nhận hàng (COD)' : 'Khởi tạo thanh toán trực tuyến',
                ]);

                return $newOrder;
            });

            // Sau khi commit transaction thành công:
            // Tự động đẩy vận đơn GHN nếu là COD
            if ($order->payment_method === 'cod') {
                try {
                    GHNService::createShippingOrder($order);
                } catch (\Throwable $e) {
                    Log::warning('Auto GHN create on COD order failed: ' . $e->getMessage());
                }
            }

            // 1. Gửi email xác nhận đơn hàng cho khách qua SMTP
            try {
                EmailService::sendOrderConfirmation($order->fresh(['items.product']));
            } catch (\Throwable $e) {
                Log::warning('Send order confirmation email failed: ' . $e->getMessage());
            }

            // 2. Gửi email cảnh báo đơn hàng mới phát sinh cho Ban Quản Trị
            try {
                EmailService::sendAdminNewOrderAlert($order->fresh(['items.product']));
            } catch (\Throwable $e) {
                Log::warning('Send admin new order alert email failed: ' . $e->getMessage());
            }

            // 3. Cảnh báo tồn kho thấp cho Ban Quản Trị nếu có sản phẩm chạm mốc <= 2 chiếc
            foreach ($lowStockProducts as $lowStock) {
                try {
                    EmailService::sendAdminLowStockAlert($lowStock['product'], $lowStock['remaining']);
                } catch (\Throwable $e) {
                    Log::warning('Send admin low stock alert email failed: ' . $e->getMessage());
                }
            }

            return response()->json($this->formatOrder($order->fresh('items'), true), 201);
        } catch (\Throwable $e) {
            Log::error('Order creation failed: ' . $e->getMessage());
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * MỤC TIÊU 4: BẢO VỆ DỮ LIỆU CÁ NHÂN & CHỐNG IDOR (PII & ORDER DATA PROTECTION)
     */
    public function show(Request $request, $id)
    {
        $order = Order::with('items')->where('id', $id)->orWhere('order_code', $id)->firstOrFail();

        // Nếu đơn đang xem đã quá hạn 15 phút thì kích hoạt expire ngay lập tức, còn lại tôn trọng cooldown 45s
        $isThisOrderOverdue = $order->order_status === 'pending'
            && $order->payment_status === 'pending'
            && $order->expires_at !== null
            && $order->expires_at->isPast();
        if (OrderExpirationService::expireOverdueOrders($isThisOrderOverdue) > 0 && $isThisOrderOverdue) {
            $order = $order->fresh('items');
        }

        $currentUser = $this->resolveCurrentUser($request);
        $isAuthorized = false;

        if ($currentUser) {
            // Admin hoặc người sở hữu tài khoản đơn hàng được xem
            $isAuthorized = ($currentUser->role === 'admin') || ((int) $currentUser->id === (int) $order->user_id);
        }

        // Nếu là đơn hàng của khách vãng lai (không gắn user_id), kiểm tra Session ID
        if (!$isAuthorized && empty($order->user_id)) {
            $sessionId = $request->header('X-Session-ID') ?: $request->input('session_id');
            if ($sessionId && $sessionId === $order->session_id) {
                $isAuthorized = true;
            }
        }

        // Cho phép khách tra cứu bằng email hoặc số điện thoại đặt hàng (verify_key)
        if (!$isAuthorized && $request->filled('verify_key')) {
            $verifyKey = trim($request->input('verify_key'));
            if (
                strcasecmp($verifyKey, (string) $order->customer_email) === 0 ||
                $verifyKey === (string) $order->customer_phone
            ) {
                $isAuthorized = true;
            }
        }

        if (!$isAuthorized) {
            return response()->json([
                'message' => 'Bạn không có quyền truy cập thông tin chi tiết đơn hàng này.',
            ], 403);
        }

        return response()->json($this->formatOrder($order, true));
    }

    public function index(Request $request)
    {
        $currentUser = $this->resolveCurrentUser($request);
        $isAdmin = $currentUser && $currentUser->role === 'admin';

        if (!$isAdmin) {
            return response()->json([
                'message' => 'Forbidden: Bạn không có quyền truy cập danh sách đơn hàng toàn hệ thống.',
            ], 403);
        }

        $orders = Order::with('items')->orderBy('created_at', 'desc')->get()->map(function ($order) {
            $data = $this->formatOrder($order, true);
            $data['item_count'] = $order->items->sum('quantity');
            return $data;
        });

        return response()->json($orders);
    }

    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|string',
        ]);

        $order = Order::findOrFail($id);
        $oldStatus = $order->order_status;
        $newStatus = $request->status;

        // Nếu chuyển sang trạng thái đã hủy
        if ($newStatus === 'cancelled' && $oldStatus !== 'cancelled') {
            $order->cancel_reason = $request->input('reason', 'Admin cập nhật hủy đơn');
            $currentUser = $this->resolveCurrentUser($request);

            // 1. Hoàn lại kho sản phẩm và ghi nhận sổ cái kho
            foreach ($order->items as $item) {
                $p = Product::find($item->product_id);
                if ($p) {
                    $qtyBefore = (int) $p->stock;
                    $p->increment('stock', $item->quantity);
                    $qtyAfter = $qtyBefore + (int) $item->quantity;

                    \App\Models\InventoryMovement::recordMovement(
                        $p->id,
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

            // 2. Nếu đã có mã vận đơn GHN thì gọi API hủy đơn trên GHN
            if ($order->tracking_code && !str_starts_with($order->tracking_code, '#GHN')) {
                try {
                    GHNService::cancelOrder($order->tracking_code);
                } catch (\Throwable $e) {
                    Log::warning('Cancel order on GHN failed: ' . $e->getMessage());
                }
            }
        }

        $order->order_status = $newStatus;
        $order->save();

        if ($oldStatus !== $newStatus) {
            try {
                EmailService::sendOrderStatusUpdated($order->fresh(['items.product']), $newStatus, $order->cancel_reason);
            } catch (\Throwable $e) {
                Log::warning('Api updateStatus order status email failed: ' . $e->getMessage());
            }
        }

        return response()->json([
            'message' => 'Cập nhật trạng thái đơn hàng thành công!',
            'order' => $this->formatOrder($order->fresh('items'), true),
        ]);
    }

    /**
     * Khách hàng thông báo đã chuyển khoản VietQR (Bắt buộc auth.token + throttle + chủ đơn/Admin, KHÔNG tự đổi payment_status)
     */
    public function notifyTransfer(Request $request, $id)
    {
        OrderExpirationService::expireOverdueOrders();

        $currentUser = $request->user() ?: $this->resolveCurrentUser($request);
        if (!$currentUser) {
            return response()->json([
                'message' => 'Unauthorized: Vui lòng đăng nhập để thông báo chuyển khoản.',
            ], 401);
        }

        $order = Order::with('items')->where('id', $id)->orWhere('order_code', $id)->firstOrFail();

        $isAuthorized = ($currentUser->role === 'admin')
            || (!empty($order->user_id) && (int) $currentUser->id === (int) $order->user_id)
            || (strcasecmp((string) $currentUser->email, (string) $order->customer_email) === 0);

        if (!$isAuthorized) {
            return response()->json([
                'message' => 'Bạn không có quyền thao tác trên đơn hàng này.',
            ], 403);
        }

        if (in_array($order->order_status, ['cancelled', 'returned', 'refund_pending'], true)) {
            return response()->json([
                'message' => 'Đơn hàng này đã bị hủy hoặc đang trong quy trình hoàn trả.',
                'order' => $this->formatOrder($order, true),
            ], 422);
        }

        if (in_array($order->payment_status, ['paid', 'completed'], true)) {
            return response()->json([
                'already_paid' => true,
                'message' => 'Đơn hàng của bạn đã được xác nhận thanh toán thành công!',
                'order' => $this->formatOrder($order, true),
            ]);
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

        return response()->json([
            'already_paid' => false,
            'message' => 'Đã ghi nhận thông báo chuyển khoản! Đơn hàng đang chờ hệ thống hoặc Quản trị viên đối soát xác nhận thanh toán.',
            'order' => $this->formatOrder($order->fresh('items'), true),
        ]);
    }

    public function confirmPayment(Request $request, $id)
    {
        $currentUser = $this->resolveCurrentUser($request);
        $actorNote = $currentUser ? "Admin #{$currentUser->id} ({$currentUser->name})" : "Quản trị viên Hệ thống";

        $txResult = DB::transaction(function () use ($id, $actorNote) {
            $order = Order::where('id', $id)->orWhere('order_code', $id)->lockForUpdate()->firstOrFail();

            // 1. Kiểm tra tính toàn vẹn trạng thái sau khi đã khóa dòng (State machine guard)
            if (
                in_array($order->order_status, ['cancelled', 'returned', 'refund_pending'], true) ||
                in_array($order->payment_status, ['refunded', 'refund_pending'], true)
            ) {
                return [
                    'http_status' => 422,
                    'newly_paid' => false,
                    'payload' => [
                        'message' => 'Không thể xác nhận thanh toán cho đơn hàng đã bị hủy hoặc hoàn trả.',
                    ],
                ];
            }

            if (in_array($order->payment_status, ['completed', 'paid'], true)) {
                return [
                    'http_status' => 200,
                    'newly_paid' => false,
                    'payload' => [
                        'message' => 'Đơn hàng này đã được xác nhận thanh toán trước đó.',
                        'order' => $this->formatOrder($order->fresh('items'), true),
                    ],
                ];
            }

            $order->payment_status = 'completed';
            if ($order->order_status === 'pending') {
                $order->order_status = 'shipping'; // Tự động duyệt sang shipping khi thanh toán thành công
            }
            $order->save();

            // 2. Ghi nhận giao dịch vào sổ cái PaymentTransaction để đồng bộ Phân hệ Tài chính
            $gateway = in_array($order->payment_method, ['vietqr', 'bank_transfer'], true) ? 'vietqr' : ($order->payment_method ?: 'vietqr');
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
                'http_status' => 200,
                'newly_paid' => true,
                'order_id' => $order->id,
            ];
        });

        if (empty($txResult['newly_paid'])) {
            return response()->json($txResult['payload'], $txResult['http_status']);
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
                    \App\Services\GHNService::createShippingOrder($freshOrder);
                } catch (\Throwable $e) {
                    Log::warning('Auto GHN create on confirmPayment failed: ' . $e->getMessage());
                }
            }
        }

        $finalOrder = Order::with('items')->findOrFail($txResult['order_id']);

        return response()->json([
            'message' => 'Xác nhận thanh toán thành công! Giao dịch đã được đồng bộ và email xác nhận đã được gửi đến quý khách.',
            'order' => $this->formatOrder($finalOrder, true),
        ]);
    }

    /**
     * MỤC TIÊU 3: HOÀN THIỆN LUỒNG HỦY ĐƠN & TÀI CHÍNH (COD VS ONLINE REFUND_PENDING)
     * Bọc DB::transaction + lockForUpdate trên Order & Product, chặn tuyệt đối double-restock.
     */
    public function cancelOrder(Request $request, $id)
    {
        $orderPreview = Order::where('id', $id)->orWhere('order_code', $id)->firstOrFail();

        // 0. KIỂM TRA QUYỀN SỞ HỮU ĐƠN HÀNG (CHỐNG LỖ HỔNG IDOR)
        $currentUser = $this->resolveCurrentUser($request);
        $isAuthorized = false;

        if ($currentUser) {
            $isAuthorized = ($currentUser->role === 'admin') || ((int) $currentUser->id === (int) $orderPreview->user_id);
        }

        // Khách vãng lai (không gắn user_id), đối chiếu theo session_id
        if (!$isAuthorized && empty($orderPreview->user_id)) {
            $sessionId = $request->header('X-Session-ID') ?: $request->input('session_id');
            if ($sessionId && $sessionId === $orderPreview->session_id) {
                $isAuthorized = true;
            }
        }

        // Khách tra cứu qua email hoặc số điện thoại (verify_key)
        if (!$isAuthorized && $request->filled('verify_key')) {
            $verifyKey = trim($request->input('verify_key'));
            if (
                strcasecmp($verifyKey, (string) $orderPreview->customer_email) === 0 ||
                $verifyKey === (string) $orderPreview->customer_phone
            ) {
                $isAuthorized = true;
            }
        }

        if (!$isAuthorized) {
            return response()->json([
                'message' => 'Bạn không có quyền thực hiện thao tác hủy đơn hàng này.',
            ], 403);
        }

        $reason = $request->filled('reason') ? trim($request->input('reason')) : 'Khách hàng yêu cầu hủy đơn';

        // Kiểm tra trước yêu cầu thông tin ngân hàng nếu đơn online đã thanh toán
        $isOnlinePaidPreview = in_array($orderPreview->payment_status, ['paid', 'completed'], true);
        if (
            $isOnlinePaidPreview &&
            !in_array($orderPreview->order_status, ['delivered', 'completed', 'cancelled', 'refund_pending', 'returned', 'return', 'returning', 'shipping', 'delivering'], true)
        ) {
            $request->validate([
                'bank_name' => 'required|string|max:100',
                'bank_account_number' => 'required|string|max:50',
                'bank_account_holder' => 'required|string|max:100',
            ], [
                'bank_name.required' => 'Vui lòng cung cấp tên ngân hàng nhận tiền hoàn.',
                'bank_account_number.required' => 'Vui lòng cung cấp số tài khoản nhận tiền hoàn.',
                'bank_account_holder.required' => 'Vui lòng cung cấp tên chủ tài khoản nhận tiền hoàn.',
            ]);
        }

        // Thực hiện kiểm tra trạng thái, hoàn kho và cập nhật đơn nguyên tử trong DB::transaction + lockForUpdate
        $txResult = DB::transaction(function () use ($orderPreview, $request, $reason, $currentUser) {
            $order = Order::with('items')->where('id', $orderPreview->id)->lockForUpdate()->firstOrFail();

            // 1. Chặn hủy lại nếu đơn đã hoàn tất, đã hủy, đang chờ hoàn tiền hoặc đã hoàn hàng (triệt tiêu double-restock)
            if (
                in_array($order->order_status, ['delivered', 'completed', 'cancelled', 'refund_pending', 'returned', 'return', 'returning'], true) ||
                in_array($order->payment_status, ['refund_pending', 'refunded'], true)
            ) {
                return [
                    'http_status' => 400,
                    'cancelled' => false,
                    'payload' => [
                        'message' => 'Đơn hàng này đã kết thúc, đã bị hủy hoặc đang trong quy trình hoàn tiền trước đó.',
                    ],
                ];
            }

            // 2. Chặn hủy nếu đang giao hàng
            if (in_array($order->order_status, ['shipping', 'delivering'], true)) {
                return [
                    'http_status' => 400,
                    'cancelled' => false,
                    'payload' => [
                        'message' => 'Đơn hàng đang trong quá trình vận chuyển giao hàng, hệ thống không cho phép Hủy!',
                    ],
                ];
            }

            $isOnlinePaid = in_array($order->payment_status, ['paid', 'completed'], true);

            // Nếu chuyển trạng thái từ unpaid sang paid đúng lúc race condition mà thiếu thông tin bank
            if ($isOnlinePaid && (!$request->filled('bank_name') || !$request->filled('bank_account_number') || !$request->filled('bank_account_holder'))) {
                return [
                    'http_status' => 422,
                    'cancelled' => false,
                    'payload' => [
                        'message' => 'Đơn hàng đã thanh toán trực tuyến, vui lòng cung cấp đầy đủ thông tin tài khoản ngân hàng để nhận tiền hoàn.',
                    ],
                ];
            }

            // Hoàn tồn kho với lockForUpdate trên từng Product
            foreach ($order->items as $item) {
                $p = Product::where('id', $item->product_id)->lockForUpdate()->first();
                if ($p) {
                    $qtyBefore = (int) $p->stock;
                    $p->increment('stock', (int) $item->quantity);
                    $qtyAfter = $qtyBefore + (int) $item->quantity;

                    \App\Models\InventoryMovement::recordMovement(
                        $p->id,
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
                $order->bank_name = trim((string) $request->bank_name);
                $order->bank_account_number = trim((string) $request->bank_account_number);
                $order->bank_account_holder = trim((string) $request->bank_account_holder);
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
                'http_status' => 200,
                'cancelled' => true,
                'is_online_paid' => $isOnlinePaid,
                'order_id' => $order->id,
            ];
        });

        if (empty($txResult['cancelled'])) {
            return response()->json($txResult['payload'], $txResult['http_status']);
        }

        $order = Order::with(['items.product'])->findOrFail($txResult['order_id']);

        // Hủy vận đơn GHN nếu có (thực hiện ngoài transaction)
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

            return response()->json([
                'message' => 'Đã tiếp nhận yêu cầu hủy đơn và hoàn tiền! Số lượng sản phẩm đã được hoàn lại kho. Ban quản trị sẽ chuyển khoản hoàn tiền vào số tài khoản của bạn trong 24h.',
                'order' => $this->formatOrder($order, true),
            ]);
        }

        try {
            EmailService::sendOrderStatusUpdated($order, 'cancelled', $reason);
        } catch (\Throwable $e) {
            Log::warning('Send cancel order email failed: ' . $e->getMessage());
        }

        return response()->json([
            'message' => 'Đã hủy đơn hàng thành công! Số lượng sản phẩm đã được hoàn lại kho.',
            'order' => $this->formatOrder($order, true),
        ]);
    }

    /**
     * KHÁCH HÀNG YÊU CẦU TRẢ HÀNG & HOÀN TIỀN (RETURN GOODS & REFUND) KHI ĐƠN ĐÃ GIAO
     */
    public function requestReturn(Request $request, $id)
    {
        $order = Order::where('id', $id)->orWhere('order_code', $id)->firstOrFail();

        $currentUser = $this->resolveCurrentUser($request);
        $isAuthorized = false;

        if ($currentUser) {
            $isAuthorized = ($currentUser->role === 'admin') || ((int) $currentUser->id === (int) $order->user_id);
        }

        if (!$isAuthorized && empty($order->user_id)) {
            $sessionId = $request->header('X-Session-ID') ?: $request->input('session_id');
            if ($sessionId && $sessionId === $order->session_id) {
                $isAuthorized = true;
            }
        }

        if (!$isAuthorized) {
            return response()->json([
                'message' => 'Bạn không có quyền thực hiện thao tác trên đơn hàng này.',
            ], 403);
        }

        if (!in_array($order->order_status, ['delivered', 'completed'])) {
            return response()->json([
                'message' => 'Chỉ có thể yêu cầu trả hàng cho đơn đã nhận hàng thành công.',
            ], 400);
        }

        $request->validate([
            'reason' => 'required|string|max:500',
            'bank_name' => 'required|string|max:100',
            'bank_account_number' => 'required|string|max:50',
            'bank_account_holder' => 'required|string|max:100',
        ], [
            'reason.required' => 'Vui lòng cung cấp lý do yêu cầu trả hàng/hoàn tiền.',
            'bank_name.required' => 'Vui lòng cung cấp tên ngân hàng nhận tiền hoàn.',
            'bank_account_number.required' => 'Vui lòng cung cấp số tài khoản nhận tiền hoàn.',
            'bank_account_holder.required' => 'Vui lòng cung cấp tên chủ tài khoản nhận tiền hoàn.',
        ]);

        $reason = trim($request->input('reason'));

        DB::transaction(function () use ($order, $request, $reason, $currentUser) {
            $order->order_status = 'refund_pending';
            $order->payment_status = 'refund_pending';
            $order->bank_name = trim($request->bank_name);
            $order->bank_account_number = trim($request->bank_account_number);
            $order->bank_account_holder = trim($request->bank_account_holder);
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
        });

        // Gửi email cảnh báo cho Ban Quản Trị & Kế toán để đối soát
        try {
            EmailService::sendAdminRefundRequestAlert($order->fresh(['items.product']), $reason);
        } catch (\Throwable $e) {
            Log::warning('Send admin return refund alert email failed: ' . $e->getMessage());
        }

        try {
            EmailService::sendOrderStatusUpdated($order->fresh(['items.product']), 'refund_pending', "Khách yêu cầu trả hàng & hoàn tiền: {$reason}");
        } catch (\Throwable $e) {
            Log::warning('Send return request status email failed: ' . $e->getMessage());
        }

        return response()->json([
            'message' => 'Đã tiếp nhận yêu cầu trả hàng & hoàn tiền! Cửa hàng sẽ liên hệ xác nhận thu hồi và hoàn tiền vào tài khoản ngân hàng của bạn.',
            'order' => $this->formatOrder($order->fresh('items'), true),
        ]);
    }
}
