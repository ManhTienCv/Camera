<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Services\EmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmailTemplatesRenderTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{to: string, subject: string, html: string}> */
    protected array $capturedEmails = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->capturedEmails = [];

        // Cô lập hoàn toàn: không bao giờ phát sinh request thật ra Brevo hay SMTP
        Mail::fake();
        config([
            'services.brevo.api_key' => 'test-isolated-fake-key',
            'services.brevo.sender_email' => 'no-reply@camerahub.test',
            'services.brevo.sender_name' => 'CameraHub Test',
            'mail.default' => 'array',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://api.brevo.com/v3/smtp/email' => function (HttpClientRequest $request) {
                $payload = $request->data();
                $this->capturedEmails[] = [
                    'to' => (string) ($payload['to'][0]['email'] ?? ''),
                    'subject' => (string) ($payload['subject'] ?? ''),
                    'html' => (string) ($payload['htmlContent'] ?? ''),
                ];

                return Http::response(['messageId' => '<test-isolated-msg-id>'], 201);
            },
        ]);
    }

    protected function createFixtures(): array
    {
        $category = Category::create([
            'name' => 'Máy ảnh Mirrorless',
            'slug' => 'may-anh-mirrorless-' . uniqid(),
        ]);

        $product = Product::create([
            'name' => 'Fujifilm X-T5 Silver',
            'slug' => 'fujifilm-x-t5-silver-' . uniqid(),
            'brand' => 'Fujifilm',
            'category_id' => $category->id,
            'price' => 42990000,
            'stock' => 2,
            'status' => 'active',
        ]);

        $user = User::create([
            'name' => 'Nguyen Minh Duc',
            'email' => 'duc.test@example.com',
            'password' => bcrypt('secret123'),
            'role' => 'customer',
        ]);

        $order = Order::create([
            'order_code' => 'CAM-RENDER01',
            'user_id' => $user->id,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_phone' => '0912345678',
            'shipping_address' => '25 Láng Hạ, Đống Đa',
            'city' => 'Hà Nội',
            'payment_method' => 'vietqr',
            'payment_status' => 'paid',
            'total_amount' => 42990000,
            'order_status' => 'shipping',
            'tracking_code' => 'GHN987654',
            'bank_name' => 'Vietcombank',
            'bank_account_number' => '1020304050',
            'bank_account_holder' => 'NGUYEN MINH DUC',
            'refund_ref_code' => 'REF-2026-001',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'name' => $product->name,
            'price' => $product->price,
            'quantity' => 1,
            'image_url' => '',
        ]);

        $review = Review::create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'order_id' => $order->id,
            'customer_name' => $user->name,
            'rating' => 5,
            'comment' => 'Máy đẹp, đóng gói cẩn thận.',
            'status' => 'approved',
        ]);

        return [
            'product' => $product,
            'user' => $user,
            'order' => $order->fresh(['items.product']),
            'review' => $review->fresh(['user', 'product', 'order']),
        ];
    }

    public function test_all_otp_email_templates_render_without_errors(): void
    {
        $this->assertTrue(EmailService::sendRegisterOtp('otp1@example.com', 'User Mot', '123456'));
        $this->assertTrue(EmailService::sendChangeEmailOtp('otp2@example.com', 'User Hai', '654321'));
        $this->assertTrue(EmailService::sendForgotPasswordOtp('otp3@example.com', 'User Ba', '999888'));

        $this->assertCount(3, $this->capturedEmails);
        $this->assertStringContainsString('123456', $this->capturedEmails[0]['html']);
        $this->assertStringContainsString('Xác Thực Đăng Ký Tài Khoản', $this->capturedEmails[0]['html']);
        $this->assertStringContainsString('654321', $this->capturedEmails[1]['html']);
        $this->assertStringContainsString('Xác Nhận Thay Đổi Email', $this->capturedEmails[1]['html']);
        $this->assertStringContainsString('999888', $this->capturedEmails[2]['html']);
        $this->assertStringContainsString('Khôi Phục Mật Khẩu Tài Khoản', $this->capturedEmails[2]['html']);
    }

    public function test_all_order_payment_account_admin_and_review_templates_render_cleanly(): void
    {
        $fixtures = $this->createFixtures();
        $order = $fixtures['order'];
        $user = $fixtures['user'];
        $product = $fixtures['product'];
        $review = $fixtures['review'];

        $this->assertTrue(EmailService::sendOrderConfirmation($order));
        $this->assertTrue(EmailService::sendPaymentSuccessNotification($order));
        $this->assertTrue(EmailService::sendOrderStatusUpdated($order, 'processing'));
        $this->assertTrue(EmailService::sendOrderStatusUpdated($order, 'shipping'));
        $this->assertTrue(EmailService::sendOrderStatusUpdated($order, 'completed'));
        $this->assertTrue(EmailService::sendOrderStatusUpdated($order, 'cancelled', 'Khách yêu cầu đổi máy'));
        $this->assertTrue(EmailService::sendWelcomeRegistration($user));
        $this->assertTrue(EmailService::sendLoginNotification($user, '10.0.0.1', 'Mozilla/5.0 (Windows NT 10.0) Chrome/126.0'));
        $this->assertTrue(EmailService::sendAdminNewOrderAlert($order));
        $this->assertTrue(EmailService::sendAdminLowStockAlert($product, 1));
        $this->assertTrue(EmailService::sendAdminLowStockAlert($product, 0));
        $this->assertTrue(EmailService::sendAdminRefundRequestAlert($order, 'Đổi sang ống kính khác'));
        $this->assertTrue(EmailService::sendRefundConfirmation($order, 'FT99887766'));
        $this->assertTrue(EmailService::sendPasswordChangedNotification($user, '10.0.0.2', 'Mozilla/5.0 (Macintosh; Mac OS X) Safari/605.1'));
        $this->assertTrue(EmailService::sendReviewReplyNotification($review, "Cảm ơn bạn rất nhiều!\nChúc bạn có nhiều bức ảnh đẹp."));

        $this->assertCount(15, $this->capturedEmails);

        foreach ($this->capturedEmails as $email) {
            $this->assertStringContainsString('<!DOCTYPE html>', $email['html']);
            $this->assertStringContainsString('CameraHub', $email['html']);
            $this->assertStringNotContainsString('undefined', strtolower($email['html']));
        }

        // Kiểm tra email payment-success có badge và mã đơn
        $this->assertStringContainsString('THANH TOÁN THÀNH CÔNG', $this->capturedEmails[1]['html']);
        $this->assertStringContainsString('CAM-RENDER01', $this->capturedEmails[1]['html']);

        // Kiểm tra email review-reply giữ xuống dòng bằng <br />
        $reviewReplyHtml = $this->capturedEmails[14]['html'];
        $this->assertStringContainsString('Cảm ơn bạn rất nhiều!<br', $reviewReplyHtml);
        $this->assertStringContainsString('Chúc bạn có nhiều bức ảnh đẹp.', $reviewReplyHtml);
    }

    public function test_blade_templates_escape_xss_payloads_safely(): void
    {
        $xss = '<script>alert("xss")</script>';
        $fixtures = $this->createFixtures();
        $order = $fixtures['order'];
        $review = $fixtures['review'];

        $order->customer_name = "Khach {$xss}";
        $order->shipping_address = "123 {$xss}";
        $order->save();

        $this->assertTrue(EmailService::sendOrderConfirmation($order->fresh(['items.product'])));
        $this->assertTrue(EmailService::sendReviewReplyNotification($review, "Dòng 1 {$xss}\nDòng 2 an toàn"));

        $this->assertCount(2, $this->capturedEmails);

        foreach ($this->capturedEmails as $email) {
            $this->assertStringNotContainsString($xss, $email['html']);
            $this->assertStringContainsString('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', $email['html']);
        }

        // Xác nhận nl2br(e(...)) vẫn xuống dòng an toàn sau khi escape
        $this->assertStringContainsString('<br', $this->capturedEmails[1]['html']);
    }

    public function test_mailer_fallback_path_makes_zero_external_http_requests(): void
    {
        config(['services.brevo.api_key' => '']);

        $this->assertTrue(EmailService::sendRegisterOtp('local@example.com', 'Local Test', '112233'));

        Http::assertNothingSent();
    }
}
