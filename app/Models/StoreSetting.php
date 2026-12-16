<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class StoreSetting extends Model
{
    protected $table = 'store_settings';

    protected $fillable = [
        'key',
        'value',
    ];

    public const CACHE_KEY = 'camerahub_store_settings_public';

    /**
     * Whitelist cài đặt công khai an toàn (tuyệt đối không chứa API key / secret)
     */
    public const DEFAULTS = [
        'storeName' => 'CameraHub Vietnam',
        'phone' => '1900 6868',
        'email' => 'support@camerahub.vn',
        'address' => '123 Nguyễn Huệ, Bến Nghé, Quận 1, TP. Hồ Chí Minh',
        'businessHours' => '08:30 - 21:30 (Thứ 2 - Chủ Nhật)',
        'socialFacebook' => 'https://facebook.com/camerahub.vn',
        'socialYoutube' => 'https://youtube.com/@camerahub',
        'socialZalo' => 'https://zalo.me/0909123456',

        'shippingFee' => 30000,
        'freeShippingThreshold' => 1000000,
        'ghnShopId' => '',
        'ghnDefaultWardCode' => '',

        'bankId' => 'VCB',
        'bankName' => 'Vietcombank',
        'bankFullName' => 'Ngân hàng TMCP Ngoại Thương Việt Nam (VCB)',
        'bankAccountNumber' => '88888888',
        'bankAccountName' => 'NGUYEN MANH TIEN',
        'isCodEnabled' => true,
        'isVietQrEnabled' => true,
        'isMomoEnabled' => true,
        'momoEnvironment' => 'sandbox',

        'returnPolicy' => 'Bảo hành chính hãng 24 tháng, 1 đổi 1 trong 30 ngày đối với lỗi kỹ thuật từ nhà sản xuất.',
        'maintenanceMode' => false,
    ];

    public static function getAllPublic(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 60, function () {
                $merged = self::DEFAULTS;

                if (!Schema::hasTable('store_settings')) {
                    return $merged;
                }

                $rows = self::whereIn('key', array_keys(self::DEFAULTS))->get();
                foreach ($rows as $row) {
                    $decoded = json_decode((string) $row->value, true);
                    $val = json_last_error() === JSON_ERROR_NONE ? $decoded : $row->value;
                    if ($val !== null) {
                        $merged[$row->key] = $val;
                    }
                }

                // Ép kiểu chuẩn cho số & boolean
                $merged['shippingFee'] = max(0, (float) ($merged['shippingFee'] ?? 30000));
                $merged['freeShippingThreshold'] = max(0, (float) ($merged['freeShippingThreshold'] ?? 1000000));
                $merged['isCodEnabled'] = (bool) ($merged['isCodEnabled'] ?? true);
                $merged['isVietQrEnabled'] = (bool) ($merged['isVietQrEnabled'] ?? true);
                $merged['isMomoEnabled'] = (bool) ($merged['isMomoEnabled'] ?? true);
                $merged['maintenanceMode'] = (bool) ($merged['maintenanceMode'] ?? false);

                return $merged;
            });
        } catch (\Throwable $e) {
            Log::warning('StoreSetting::getAllPublic fallback to defaults: ' . $e->getMessage());
            return self::DEFAULTS;
        }
    }

    public static function getShippingPolicy(): array
    {
        $settings = self::getAllPublic();

        return [
            'freeShippingThreshold' => (float) ($settings['freeShippingThreshold'] ?? 1000000),
            'shippingFee' => (float) ($settings['shippingFee'] ?? 30000),
        ];
    }

    public static function upsertMany(array $payload): array
    {
        $allowedKeys = array_keys(self::DEFAULTS);

        foreach ($payload as $key => $value) {
            if (!in_array($key, $allowedKeys, true)) {
                continue;
            }

            self::updateOrCreate(
                ['key' => $key],
                ['value' => json_encode($value, JSON_UNESCAPED_UNICODE)]
            );
        }

        Cache::forget(self::CACHE_KEY);

        return self::getAllPublic();
    }
}
