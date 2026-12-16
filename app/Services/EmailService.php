<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EmailService
{
    /**
     * Centralized Email Sender:
     * - Hỗ trợ Brevo REST API (HTTPS cổng 443 - hoạt động 100% trên Render không bao giờ bị chặn)
     * - Tự động fallback sang Laravel Mailer (SMTP / Log) nếu không có cấu hình Brevo
     */
    public static function sendMail(string $toEmail, string $subject, string $fullHtml): bool
    {
        $brevoApiKey = (string) config('services.brevo.api_key', '');
        $mailer = (string) config('mail.default', 'log');
        $isRenderProduction = app()->isProduction() && (bool) config('services.brevo.is_render', false);

        if ($brevoApiKey !== '' || $mailer === 'brevo') {
            if ($brevoApiKey === '') {
                Log::error("Brevo API send aborted for {$toEmail}: BREVO_API_KEY is empty.");
                return false;
            }

            try {
                $fromEmail = (string) (config('services.brevo.sender_email') ?: config('mail.from.address', 'nvmtein@gmail.com'));
                $fromName = (string) (config('services.brevo.sender_name') ?: config('mail.from.name', 'CameraHub Store'));

                $response = Http::withHeaders([
                    'api-key' => $brevoApiKey,
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ])->timeout(12)->post('https://api.brevo.com/v3/smtp/email', [
                    'sender' => ['name' => $fromName, 'email' => $fromEmail],
                    'to' => [['email' => $toEmail]],
                    'subject' => $subject,
                    'htmlContent' => $fullHtml,
                ]);

                if ($response->successful()) {
                    Log::info("Email sent via Brevo API to {$toEmail} successfully. MessageId: " . ($response->json('messageId') ?? 'N/A'));
                    return true;
                }

                Log::error("Brevo API send error ({$response->status()}): " . $response->body());
            } catch (\Throwable $e) {
                Log::error("Brevo API Exception when sending to {$toEmail}: " . $e->getMessage());
            }

            // Fail-fast: không fallback xuống SMTP khi đã cấu hình Brevo để tránh treo 30-60s trên Render
            return false;
        }

        if ($isRenderProduction && $mailer === 'smtp') {
            Log::error("Email send aborted on Render Production for {$toEmail}: BREVO_API_KEY is not configured and SMTP is blocked.");
            return false;
        }

        try {
            Mail::html($fullHtml, function ($message) use ($toEmail, $subject) {
                $message->to($toEmail)->subject($subject);
            });
            return true;
        } catch (\Throwable $e) {
            Log::error("Laravel Mailer send failed to {$toEmail}: " . $e->getMessage());
            return false;
        }
    }

    public static function getAdminEmail(): string
    {
        return env('ADMIN_NOTIFICATION_EMAIL') ?: (config('mail.from.address') ?: 'nvmtein@gmail.com');
    }

    public static function sendRegisterOtp(string $toEmail, string $fullName, string $otp): bool
    {
        return self::sendOtp($toEmail, $fullName, $otp, 'register', "[CameraHub] Mã OTP xác thực đăng ký tài khoản: {$otp}", 'Xác Thực Đăng Ký Tài Khoản', 'MÃ XÁC THỰC OTP CỦA BẠN', 'Mã có hiệu lực trong vòng', 'Lưu ý: Tuyệt đối không chia sẻ mã này cho bất kỳ ai. Nếu bạn không yêu cầu đăng ký này, vui lòng bỏ qua email.');
    }

    public static function sendChangeEmailOtp(string $toEmail, string $fullName, string $otp): bool
    {
        return self::sendOtp($toEmail, $fullName, $otp, 'change_email', "[CameraHub] Mã OTP xác nhận đổi địa chỉ Email: {$otp}", 'Xác Nhận Thay Đổi Email', 'MÃ XÁC THỰC ĐỔI EMAIL', 'Mã có hiệu lực trong vòng', 'Nếu bạn không thực hiện yêu cầu này, vui lòng đổi mật khẩu ngay lập tức hoặc liên hệ hỗ trợ CameraHub.');
    }

    public static function sendForgotPasswordOtp(string $toEmail, string $fullName, string $otp): bool
    {
        return self::sendOtp($toEmail, $fullName, $otp, 'forgot_password', "[CameraHub] Mã OTP đặt lại mật khẩu của bạn: {$otp}", 'Khôi Phục Mật Khẩu Tài Khoản', 'MÃ XÁC THỰC ĐẶT LẠI MẬT KHẨU', 'Mã xác thực có hiệu lực trong vòng', 'Lưu ý: Tuyệt đối không cung cấp mã OTP này cho bất kỳ ai để bảo vệ tài khoản. Nếu bạn không thực hiện yêu cầu này, vui lòng bỏ qua email hoặc liên hệ với hỗ trợ CameraHub.');
    }

    public static function sendOrderConfirmation($order): bool
    {
        $toEmail = (string) ($order->customer_email ?? '');
        if ($toEmail === '') return false;
        $base = self::baseOrderData($order);

        return self::renderAndSend($toEmail, "[CameraHub] Xác nhận đơn hàng #{$base['orderCode']} - Đặt hàng thành công!", 'emails.order-confirmation', array_merge($base, [
            'title' => "Xác Nhận Đơn Hàng #{$base['orderCode']}",
            'paymentMethodName' => self::formatPaymentMethod($order->payment_method, 'COD'),
        ]), "order confirmation email to {$toEmail}");
    }

    public static function sendPaymentSuccessNotification($order): bool
    {
        $toEmail = (string) ($order->customer_email ?? '');
        if ($toEmail === '') return false;
        $base = self::baseOrderData($order);

        return self::renderAndSend($toEmail, "[CameraHub] ✅ Xác nhận thanh toán thành công đơn hàng #{$base['orderCode']} - Đang chuẩn bị giao hàng!", 'emails.payment-success', array_merge($base, [
            'title' => "Xác Nhận Thanh Toán Thành Công #{$base['orderCode']}",
            'badgeText' => '✅ THANH TOÁN THÀNH CÔNG',
            'badgeColor' => '#10b981',
            'paymentMethodName' => self::formatPaymentMethod($order->payment_method, 'Trực tuyến', true),
            'paidTime' => now()->format('H:i:s d/m/Y'),
        ]), "payment success email to {$toEmail}");
    }

    public static function sendOrderStatusUpdated($order, string $newStatus, ?string $reason = null): bool
    {
        $toEmail = (string) ($order->customer_email ?? '');
        if ($toEmail === '') return false;
        $base = self::baseOrderData($order);
        $meta = self::statusMeta($newStatus, $base['orderCode']);

        return self::renderAndSend($toEmail, $meta['subject'], 'emails.order-status-updated', array_merge($base, [
            'title' => "{$meta['title']} #{$base['orderCode']}",
            'badgeText' => $meta['badge'],
            'badgeColor' => $meta['color'],
            'statusColor' => $meta['color'],
            'statusStep' => $meta['step'],
            'statusTitle' => $meta['title'],
            'newStatus' => $newStatus,
            'reason' => $reason,
            'trackingCode' => $order->tracking_code ?: ($order->ghn_order_code ?: 'Đang cập nhật'),
        ]), "order status email ({$newStatus}) to {$toEmail}");
    }

    public static function sendWelcomeRegistration($user): bool
    {
        $toEmail = (string) ($user->email ?? '');
        if ($toEmail === '') return false;
        $fullName = $user->name ?: 'Bạn';

        return self::renderAndSend($toEmail, "[CameraHub] 🎉 Chào mừng {$fullName} gia nhập CameraHub - Đăng ký thành công!", 'emails.welcome-registration', [
            'title' => 'Chào Mừng Thành Viên Mới!',
            'badgeText' => '🎉 ĐĂNG KÝ THÀNH CÔNG',
            'badgeColor' => '#f17a35',
            'fullName' => $fullName,
            'toEmail' => $toEmail,
            'customerCode' => 'CAM-ACC-' . str_pad((string) $user->id, 5, '0', STR_PAD_LEFT),
            'registerTime' => now()->format('H:i:s d/m/Y'),
        ], "welcome registration email to {$toEmail}");
    }

    public static function sendLoginNotification($user, string $ip, ?string $userAgent = null): bool
    {
        $toEmail = (string) ($user->email ?? '');
        if ($toEmail === '') return false;

        return self::renderAndSend($toEmail, '[CameraHub] 🔐 Cảnh báo bảo mật: Phát hiện đăng nhập tài khoản CameraHub mới', 'emails.login-notification', [
            'title' => 'Thông Báo Đăng Nhập Tài Khoản',
            'badgeText' => '🔐 BẢO MẬT TÀI KHOẢN',
            'badgeColor' => '#2563eb',
            'fullName' => $user->name ?: 'Bạn',
            'toEmail' => $toEmail,
            'loginTime' => now()->format('H:i:s d/m/Y'),
            'clientIp' => $ip ?: 'Không xác định',
            'device' => self::formatDevice($userAgent),
        ], "login notification email to {$toEmail}");
    }

    public static function sendAdminNewOrderAlert($order): bool
    {
        $toEmail = self::getAdminEmail();
        if ($toEmail === '') return false;
        $base = self::baseOrderData($order, 'Khách hàng');

        return self::renderAndSend($toEmail, "[CameraHub Quản Trị] 🔔 Có đơn hàng mới #{$base['orderCode']} - {$base['totalAmountFormatted']} ({$base['customerName']})", 'emails.admin-new-order', array_merge($base, [
            'title' => "Thông Báo Đơn Hàng Mới #{$base['orderCode']}",
            'badgeText' => '🔔 ĐƠN HÀNG MỚI (ADMIN)',
            'badgeColor' => '#f17a35',
            'orderTime' => $order->created_at ? $order->created_at->format('H:i:s d/m/Y') : now()->format('H:i:s d/m/Y'),
            'customerPhone' => $base['phone'],
            'customerEmail' => $order->customer_email ?: 'Chưa cung cấp',
            'paymentMethodName' => self::formatPaymentMethod($order->payment_method, 'COD'),
            'isPaid' => in_array($order->payment_status, ['paid', 'completed'], true),
        ]), 'admin new order alert email');
    }

    public static function sendAdminLowStockAlert($product, int $remainingStock): bool
    {
        $toEmail = self::getAdminEmail();
        if ($toEmail === '') return false;
        $productName = $product->name ?? 'Sản phẩm máy ảnh';
        $isOutOfStock = $remainingStock <= 0;
        $subject = $isOutOfStock
            ? "[CameraHub Quản Trị] 🚨 CẢNH BÁO HẾT HÀNG: {$productName} (Tồn kho: 0)"
            : "[CameraHub Quản Trị] ⚠️ CẢNH BÁO TỒN KHO THẤP: {$productName} (Còn {$remainingStock} sp)";

        return self::renderAndSend($toEmail, $subject, 'emails.admin-low-stock', [
            'title' => "Cảnh Báo Tồn Kho: {$productName}",
            'badgeText' => $isOutOfStock ? '🚨 HẾT HÀNG TRONG KHO' : '⚠️ CẢNH BÁO TỒN KHO THẤP',
            'badgeColor' => $isOutOfStock ? '#ef4444' : '#f59e0b',
            'isOutOfStock' => $isOutOfStock,
            'remainingStock' => $remainingStock,
            'productName' => $productName,
            'sku' => $product->sku ?? ('SP-' . $product->id),
            'priceFormatted' => self::formatMoney($product->price ?? 0),
            'alertTime' => now()->format('H:i:s d/m/Y'),
        ], 'admin low stock alert email');
    }

    public static function sendAdminRefundRequestAlert($order, ?string $reason = null): bool
    {
        $toEmail = self::getAdminEmail();
        if ($toEmail === '') return false;
        $orderCode = $order->order_code ?: ('CAM-' . $order->id);
        $customerName = $order->customer_name ?: 'Khách hàng';
        $totalAmountFormatted = self::formatMoney($order->total_amount);

        return self::renderAndSend($toEmail, "[CameraHub Quản Trị] 💸 YÊU CẦU HOÀN TIỀN đơn hàng #{$orderCode} - {$totalAmountFormatted} ({$customerName})", 'emails.admin-refund-request', [
            'title' => "Yêu Cầu Hoàn Tiền Đơn #{$orderCode}",
            'badgeText' => '💸 YÊU CẦU HOÀN TIỀN (ADMIN)',
            'badgeColor' => '#dc2626',
            'orderCode' => $orderCode,
            'totalAmountFormatted' => $totalAmountFormatted,
            'customerName' => $customerName,
            'customerPhone' => $order->customer_phone ?: 'Chưa cung cấp',
            'customerEmail' => $order->customer_email ?: 'Chưa cung cấp',
            'cancelReason' => $reason ?: ($order->cancel_reason ?: 'Khách yêu cầu hủy đơn'),
            'requestTime' => now()->format('H:i:s d/m/Y'),
            'bankName' => $order->bank_name ?: 'Chưa cung cấp',
            'accountNumber' => $order->bank_account_number ?: 'Chưa cung cấp',
            'accountHolder' => $order->bank_account_holder ?: 'Chưa cung cấp',
        ], 'admin refund request alert email');
    }

    public static function sendRefundConfirmation($order, ?string $refundTxnCode = null): bool
    {
        $toEmail = (string) ($order->customer_email ?? '');
        if ($toEmail === '') return false;
        $orderCode = $order->order_code ?: ('CAM-' . $order->id);
        $customerName = $order->customer_name ?: 'Quý khách';
        $maskedAccount = $order->bank_account_number
            ? (substr($order->bank_account_number, 0, 3) . '****' . substr($order->bank_account_number, -3))
            : 'Tài khoản đã đăng ký';

        return self::renderAndSend($toEmail, "[CameraHub] 💸 Xác nhận đã hoàn tiền thành công đơn hàng #{$orderCode}", 'emails.refund-confirmation', [
            'title' => "Xác Nhận Hoàn Tiền #{$orderCode}",
            'badgeText' => '💸 HOÀN TIỀN THÀNH CÔNG',
            'badgeColor' => '#10b981',
            'orderCode' => $orderCode,
            'customerName' => $customerName,
            'totalAmountFormatted' => self::formatMoney($order->total_amount),
            'refCode' => $refundTxnCode ?: ($order->refund_ref_code ?: 'CAM-REF-' . time()),
            'refundedTime' => now()->format('H:i:s d/m/Y'),
            'bankName' => $order->bank_name ?: 'Tài khoản ngân hàng của bạn',
            'accountNumber' => $maskedAccount,
            'accountHolder' => $order->bank_account_holder ?: $customerName,
        ], 'refund confirmation email');
    }

    public static function sendPasswordChangedNotification($user, ?string $ip = null, ?string $userAgent = null): bool
    {
        $toEmail = (string) ($user->email ?? '');
        if ($toEmail === '') return false;

        return self::renderAndSend($toEmail, '[CameraHub] 🔒 Cảnh báo bảo mật: Mật khẩu tài khoản CameraHub của bạn đã được thay đổi', 'emails.password-changed', [
            'title' => 'Thông Báo Đổi Mật Khẩu Thành Công',
            'badgeText' => '🔒 BẢO MẬT TÀI KHOẢN',
            'badgeColor' => '#2563eb',
            'fullName' => $user->name ?: 'Bạn',
            'toEmail' => $toEmail,
            'changedTime' => now()->format('H:i:s d/m/Y'),
            'clientIp' => $ip ?: 'Không xác định',
            'device' => self::formatDevice($userAgent),
        ], "password changed notification email to {$toEmail}");
    }

    public static function sendReviewReplyNotification($review, string $replyContent): bool
    {
        $toEmail = (string) ($review->user?->email ?: ($review->order?->customer_email ?: ''));
        if ($toEmail === '') return false;
        $productName = $review->product?->name ?? 'Sản phẩm tại CameraHub';
        $rating = (int) $review->rating;

        return self::renderAndSend($toEmail, "[CameraHub] 💬 Phản hồi từ CameraHub cho đánh giá của bạn về: {$productName}", 'emails.review-reply', [
            'title' => "Phản Hồi Đánh Giá: {$productName}",
            'badgeText' => '💬 PHẢN HỒI ĐÁNH GIÁ',
            'badgeColor' => '#f17a35',
            'customerName' => $review->customer_name ?: ($review->user?->name ?: 'Quý khách'),
            'productName' => $productName,
            'ratingDisplay' => str_repeat('⭐', max(1, min(5, $rating))) . " ({$rating}/5 sao)",
            'customerComment' => $review->comment ?: 'Đánh giá sản phẩm',
            'replyContent' => $replyContent,
            'replyTime' => now()->format('H:i:s d/m/Y'),
        ], 'review reply notification email');
    }

    private static function sendOtp(string $toEmail, string $fullName, string $otp, string $purpose, string $subject, string $title, string $otpLabel, string $expiryText, string $securityNote): bool
    {
        return self::renderAndSend($toEmail, $subject, 'emails.otp', [
            'title' => $title,
            'purpose' => $purpose,
            'fullName' => $fullName ?: 'Quý khách',
            'targetEmail' => $toEmail,
            'otp' => $otp,
            'otpLabel' => $otpLabel,
            'expiryText' => $expiryText,
            'securityNote' => $securityNote,
        ], "{$purpose} OTP email to {$toEmail}");
    }

    private static function renderAndSend(string $toEmail, string $subject, string $view, array $data, string $context): bool
    {
        try {
            return self::sendMail($toEmail, $subject, view($view, $data)->render());
        } catch (\Throwable $e) {
            Log::error("Failed to send {$context}: " . $e->getMessage());
            return false;
        }
    }

    private static function baseOrderData($order, string $defaultCustomer = 'Quý khách'): array
    {
        return [
            'orderCode' => $order->order_code ?: ('CAM-' . $order->id),
            'customerName' => $order->customer_name ?: $defaultCustomer,
            'phone' => $order->customer_phone ?: 'Chưa cung cấp',
            'shippingAddress' => trim((string) ($order->shipping_address ?? '')) . (!empty($order->city) ? ', ' . $order->city : ''),
            'totalAmountFormatted' => self::formatMoney($order->total_amount),
            'items' => self::formatOrderItems($order->items ?? []),
        ];
    }

    private static function formatMoney($amount): string
    {
        return number_format((float) $amount, 0, ',', '.') . ' ₫';
    }

    private static function formatPaymentMethod(?string $method, string $fallback, bool $isGateway = false): string
    {
        $map = [
            'vietqr' => 'Chuyển khoản VietQR (Napas 24/7)',
            'bank_transfer' => 'Chuyển khoản ngân hàng',
            'momo' => $isGateway ? 'Ví điện tử MoMo Gateway' : 'Ví điện tử MoMo',
            'vnpay' => $isGateway ? 'Cổng thanh toán VNPAY' : 'Cổng VNPAY',
            'cod' => 'Thanh toán khi nhận hàng (COD)',
        ];
        return $map[$method ?? ''] ?? strtoupper($method ?: $fallback);
    }

    private static function formatOrderItems($items): array
    {
        $rows = [];
        foreach ($items as $item) {
            $price = (float) $item->price;
            $qty = (int) $item->quantity;
            $rows[] = [
                'name' => $item->name ?? ($item->product?->name ?? 'Thiết bị máy ảnh'),
                'quantity' => $qty,
                'priceFormatted' => self::formatMoney($price),
                'subtotalFormatted' => self::formatMoney($price * $qty),
            ];
        }
        return $rows;
    }

    private static function statusMeta(string $newStatus, string $orderCode): array
    {
        $map = [
            'processing' => ['badge' => '📦 ĐANG CHUẨN BỊ HÀNG', 'color' => '#f59e0b', 'title' => 'Đơn Hàng Đang Được Đóng Gói Chuẩn Bị', 'subject' => "[CameraHub] 📦 Đơn hàng #{$orderCode} đang được chuẩn bị và kiểm tra kỹ thuật", 'step' => 'Giai đoạn 2/4: Chuẩn bị & Đóng gói hàng'],
            'shipping' => ['badge' => '🚚 ĐANG VẬN CHUYỂN', 'color' => '#3b82f6', 'title' => 'Đơn Hàng Đang Trên Đường Giao Đến Bạn', 'subject' => "[CameraHub] 🚚 Đơn hàng #{$orderCode} đã bàn giao cho GHN Express - Đang giao hàng!", 'step' => 'Giai đoạn 3/4: Đang trên đường giao hàng'],
            'completed' => ['badge' => '🎉 GIAO HÀNG THÀNH CÔNG', 'color' => '#10b981', 'title' => 'Đơn Hàng Đã Giao Thành Công', 'subject' => "[CameraHub] 🎉 Đơn hàng #{$orderCode} đã được giao thành công!", 'step' => 'Giai đoạn 4/4: Giao hàng thành công hoàn tất'],
            'delivered' => ['badge' => '🎉 GIAO HÀNG THÀNH CÔNG', 'color' => '#10b981', 'title' => 'Đơn Hàng Đã Giao Thành Công', 'subject' => "[CameraHub] 🎉 Đơn hàng #{$orderCode} đã được giao thành công!", 'step' => 'Giai đoạn 4/4: Giao hàng thành công hoàn tất'],
            'cancelled' => ['badge' => '❌ ĐÃ HỦY ĐƠN HÀNG', 'color' => '#ef4444', 'title' => 'Thông Báo Hủy Đơn Hàng', 'subject' => "[CameraHub] ⚠️ Thông báo hủy đơn hàng #{$orderCode}", 'step' => 'Trạng thái: Đã hủy đơn'],
        ];
        return $map[$newStatus] ?? ['badge' => '📋 CẬP NHẬT TRẠNG THÁI', 'color' => '#6b7280', 'title' => 'Cập Nhật Trạng Thái Đơn Hàng', 'subject' => "[CameraHub] Cập nhật trạng thái đơn hàng #{$orderCode}", 'step' => 'Trạng thái: ' . $newStatus];
    }

    private static function formatDevice(?string $userAgent): string
    {
        if (empty($userAgent)) return 'Trình duyệt Web (Thiết bị không xác định)';

        $os = 'Máy tính / Di động';
        foreach (['Windows NT 10.0' => 'Windows 10/11', 'Windows' => 'Windows PC', 'Macintosh' => 'macOS (Apple Mac)', 'Mac OS X' => 'macOS (Apple Mac)', 'iPhone' => 'Apple iPhone', 'iPad' => 'Apple iPad', 'Android' => 'Thiết bị Android', 'Linux' => 'Linux OS'] as $needle => $label) {
            if (str_contains($userAgent, $needle)) { $os = $label; break; }
        }

        $browser = 'Trình duyệt Web';
        if (str_contains($userAgent, 'Edg/')) $browser = 'Microsoft Edge';
        elseif (str_contains($userAgent, 'Chrome/')) $browser = 'Google Chrome';
        elseif (str_contains($userAgent, 'Safari/') && !str_contains($userAgent, 'Chrome')) $browser = 'Apple Safari';
        elseif (str_contains($userAgent, 'Firefox/')) $browser = 'Mozilla Firefox';

        return "{$browser} trên {$os}";
    }
}
