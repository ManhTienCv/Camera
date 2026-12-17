<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config(['services.brevo.api_key' => '']);

        Http::preventStrayRequests();
        Http::fake([
            'https://test-payment.momo.vn/*' => Http::response([
                'resultCode' => 0,
                'payUrl' => 'https://test-payment.momo.vn/pay/fake-session',
                'qrCodeUrl' => 'https://test-payment.momo.vn/qr/fake',
                'deeplink' => 'momo://app?action=payWithApp',
                'message' => 'Successful.',
            ], 200),
        ]);
    }

    protected function createOrderFor(?User $user = null, ?string $sessionId = null, string $email = 'owner@example.com'): Order
    {
        return Order::create([
            'order_code' => 'CAM-SEC-' . strtoupper(substr(uniqid(), -6)),
            'user_id' => $user?->id,
            'session_id' => $sessionId,
            'customer_name' => $user?->name ?? 'Guest Customer',
            'customer_email' => $user?->email ?? $email,
            'customer_phone' => '0912345678',
            'shipping_address' => '123 Cầu Giấy',
            'city' => 'Hà Nội',
            'payment_method' => 'momo',
            'payment_status' => 'pending',
            'total_amount' => 1500000,
            'order_status' => 'pending',
        ]);
    }

    public function test_other_authenticated_user_gets_403_on_all_three_momo_endpoints(): void
    {
        $owner = User::factory()->create(['role' => 'customer', 'email' => 'owner@example.com']);
        $intruder = User::factory()->create(['role' => 'customer', 'email' => 'intruder@example.com']);
        $intruderToken = $intruder->createToken();

        $order = $this->createOrderFor($owner);

        $this->withHeader('Authorization', "Bearer {$intruderToken}")
            ->postJson('/api/v1/payment/momo/create', ['order_id' => $order->id])
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        $this->withHeader('Authorization', "Bearer {$intruderToken}")
            ->postJson("/api/v1/orders/{$order->id}/pay/momo")
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        $this->withHeader('Authorization', "Bearer {$intruderToken}")
            ->getJson("/api/v1/orders/{$order->id}/payment-status")
            ->assertStatus(403)
            ->assertJson(['success' => false]);

        // Đảm bảo không tạo bản ghi PaymentTransaction rác nào khi bị chặn
        $this->assertEquals(0, PaymentTransaction::where('order_id', $order->id)->count());
    }

    public function test_unauthenticated_and_revoked_token_requests_get_401_on_user_order_momo_endpoints(): void
    {
        $owner = User::factory()->create(['role' => 'customer', 'email' => 'member@example.com']);
        $order = $this->createOrderFor($owner);

        // 1. Chưa đăng nhập gọi đơn của tài khoản đã đăng ký -> 401
        $this->postJson('/api/v1/payment/momo/create', ['order_id' => $order->id])->assertStatus(401);
        $this->postJson("/api/v1/orders/{$order->id}/pay/momo")->assertStatus(401);
        $this->getJson("/api/v1/orders/{$order->id}/payment-status")->assertStatus(401);

        // 2. Token đã đăng xuất (revoked) cũng bị chặn 401 nhờ User::resolveByToken()
        $token = $owner->createToken();
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/auth/logout')
            ->assertStatus(200);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/v1/orders/{$order->id}/payment-status")
            ->assertStatus(401);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson("/api/v1/orders/{$order->id}/pay/momo")
            ->assertStatus(401);
    }

    public function test_guest_order_rejects_wrong_session_with_403_and_allows_matching_session(): void
    {
        $guestOrder = $this->createOrderFor(null, 'sess_valid_guest_999', 'guest@example.com');

        // Thiếu X-Session-ID -> 401
        $this->getJson("/api/v1/orders/{$guestOrder->id}/payment-status")->assertStatus(401);

        // Sai X-Session-ID -> 403 trên cả 3 endpoint
        $this->withHeader('X-Session-ID', 'sess_wrong_attacker')
            ->postJson('/api/v1/payment/momo/create', ['order_id' => $guestOrder->id])
            ->assertStatus(403);

        $this->withHeader('X-Session-ID', 'sess_wrong_attacker')
            ->postJson("/api/v1/orders/{$guestOrder->id}/pay/momo")
            ->assertStatus(403);

        $this->withHeader('X-Session-ID', 'sess_wrong_attacker')
            ->getJson("/api/v1/orders/{$guestOrder->id}/payment-status")
            ->assertStatus(403);

        // Khớp chặt X-Session-ID -> 200 bình thường
        $this->withHeader('X-Session-ID', 'sess_valid_guest_999')
            ->getJson("/api/v1/orders/{$guestOrder->id}/payment-status")
            ->assertStatus(200)
            ->assertJson(['order_code' => $guestOrder->order_code, 'is_paid' => false]);

        $this->withHeader('X-Session-ID', 'sess_valid_guest_999')
            ->postJson('/api/v1/payment/momo/create', ['order_id' => $guestOrder->id])
            ->assertStatus(200)
            ->assertJson(['success' => true]);
    }

    public function test_order_owner_email_match_and_admin_can_access_momo_endpoints(): void
    {
        $owner = User::factory()->create(['role' => 'customer', 'email' => 'buyer@example.com']);
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'admin.sec@example.com']);

        $ownerToken = $owner->createToken();
        $adminToken = $admin->createToken();

        $userOrder = $this->createOrderFor($owner);
        // Đơn tạo trước khi gắn user_id nhưng trùng customer_email không phân biệt hoa thường
        $emailMatchedOrder = $this->createOrderFor(null, 'sess_legacy', 'BUYER@EXAMPLE.COM');

        $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->getJson("/api/v1/orders/{$userOrder->id}/payment-status")
            ->assertStatus(200)
            ->assertJson(['order_code' => $userOrder->order_code]);

        $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->postJson("/api/v1/orders/{$userOrder->id}/pay/momo")
            ->assertStatus(200)
            ->assertJson(['success' => true]);

        $this->withHeader('Authorization', "Bearer {$ownerToken}")
            ->getJson("/api/v1/orders/{$emailMatchedOrder->id}/payment-status")
            ->assertStatus(200)
            ->assertJson(['order_code' => $emailMatchedOrder->order_code]);

        $this->withHeader('Authorization', "Bearer {$adminToken}")
            ->getJson("/api/v1/orders/{$userOrder->id}/payment-status")
            ->assertStatus(200);
    }

    public function test_login_rate_limiter_blocks_11th_attempt_with_429_without_locking_other_email_on_same_ip(): void
    {
        $victimEmail = 'bruteforce.target@example.com';
        $otherEmail = 'innocent.user@example.com';

        User::factory()->create([
            'email' => $victimEmail,
            'password' => bcrypt('CorrectPass123!'),
            'role' => 'customer',
        ]);
        User::factory()->create([
            'email' => $otherEmail,
            'password' => bcrypt('InnocentPass123!'),
            'role' => 'customer',
        ]);

        // Dọn bộ đếm sạch cho test
        RateLimiter::clear('login:' . $victimEmail . '|127.0.0.1');
        RateLimiter::clear('login:' . $otherEmail . '|127.0.0.1');

        // 10 lần sai liên tiếp với cùng cặp email + IP -> trả 401 (chưa bị 429)
        for ($i = 1; $i <= 10; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => $victimEmail,
                'password' => 'WrongPassword' . $i,
            ])->assertStatus(401);
        }

        // Lần thứ 11 -> bị chặn HTTP 429 đúng khung JSON + header Retry-After
        $throttled = $this->postJson('/api/v1/auth/login', [
            'email' => $victimEmail,
            'password' => 'CorrectPass123!',
        ]);
        $throttled->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJson(['success' => false])
            ->assertJsonStructure(['success', 'message', 'retry_after']);

        // Email khác trên cùng IP vẫn đăng nhập bình thường (không bị khóa oan chung Wi-Fi/proxy)
        $this->postJson('/api/v1/auth/login', [
            'email' => $otherEmail,
            'password' => 'InnocentPass123!',
        ])->assertStatus(200)
            ->assertJsonStructure(['token', 'user']);
    }

    public function test_cors_config_restricts_methods_and_blocks_wildcard_origin_in_production(): void
    {
        $expectedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];
        $this->assertSame($expectedMethods, config('cors.allowed_methods'));
        $this->assertNotContains('*', config('cors.allowed_methods'));

        $keys = ['APP_ENV', 'CORS_ALLOWED_ORIGINS', 'FRONTEND_URL'];
        $backup = [];
        foreach ($keys as $key) {
            $backup[$key] = [
                'getenv' => getenv($key),
                'hasEnv' => array_key_exists($key, $_ENV),
                'envVal' => $_ENV[$key] ?? null,
                'hasServer' => array_key_exists($key, $_SERVER),
                'serverVal' => $_SERVER[$key] ?? null,
            ];
        }

        $setEnv = static function (string $key, ?string $value): void {
            if ($value === null) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        };

        try {
            // Case 1: Production với CORS_ALLOWED_ORIGINS='*' -> phải lọc bỏ '*' và fallback về FRONTEND_URL
            $setEnv('APP_ENV', 'production');
            $setEnv('CORS_ALLOWED_ORIGINS', '*');
            $setEnv('FRONTEND_URL', 'https://camera-manhtien.vercel.app/');
            $prodConfig = require config_path('cors.php');

            $this->assertSame($expectedMethods, $prodConfig['allowed_methods']);
            $this->assertNotContains('*', $prodConfig['allowed_origins']);
            $this->assertSame(['https://camera-manhtien.vercel.app'], $prodConfig['allowed_origins']);

            // Case 2: Production với CORS_ALLOWED_ORIGINS='https://camera-manhtien.vercel.app, *' -> giữ domain hợp lệ, bỏ '*'
            $setEnv('CORS_ALLOWED_ORIGINS', 'https://camera-manhtien.vercel.app/, *');
            $prodMixedConfig = require config_path('cors.php');
            $this->assertSame(['https://camera-manhtien.vercel.app'], $prodMixedConfig['allowed_origins']);

            // Case 3: Non-production không đặt CORS_ALLOWED_ORIGINS -> cho phép cả FRONTEND_URL và localhost
            $setEnv('APP_ENV', 'local');
            $setEnv('CORS_ALLOWED_ORIGINS', '');
            $localConfig = require config_path('cors.php');

            $this->assertContains('https://camera-manhtien.vercel.app', $localConfig['allowed_origins']);
            $this->assertContains('http://localhost:5173', $localConfig['allowed_origins']);
            $this->assertNotContains('*', $localConfig['allowed_origins']);
        } finally {
            foreach ($keys as $key) {
                $b = $backup[$key];
                $b['getenv'] === false ? putenv($key) : putenv("{$key}={$b['getenv']}");
                if ($b['hasEnv']) {
                    $_ENV[$key] = $b['envVal'];
                } else {
                    unset($_ENV[$key]);
                }
                if ($b['hasServer']) {
                    $_SERVER[$key] = $b['serverVal'];
                } else {
                    unset($_SERVER[$key]);
                }
            }
        }
    }
}
