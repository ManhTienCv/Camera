<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ImageUploadService
{
    public const DEFAULT_PRODUCT_PLACEHOLDER = 'https://images.unsplash.com/photo-1516035069371-29a1b244cc32?auto=format&fit=crop&q=80&w=1000';
    private const MAX_IMAGE_BYTES = 5 * 1024 * 1024; // 5MB

    /**
     * Xử lý ảnh sản phẩm / gallery:
     * - URL http/https hoặc path /storage/, /uploads/ hợp lệ -> giữ nguyên
     * - Base64 data:image/... -> upload lên Cloudinary (nếu đã cấu hình) hoặc disk public (storage/app/public/uploads/...)
     * - TUYỆT ĐỐI không fallback trả về chuỗi base64 thô để lưu vào MySQL.
     */
    public static function storeImage(?string $imageData, string $subfolder = 'products'): string
    {
        $trimmed = trim((string) $imageData);
        if ($trimmed === '') {
            return self::DEFAULT_PRODUCT_PLACEHOLDER;
        }

        // URL ngoài hợp lệ hoặc đường dẫn file đã lưu sẵn
        if (!str_starts_with($trimmed, 'data:')) {
            if (preg_match('/^https?:\/\//i', $trimmed) && filter_var($trimmed, FILTER_VALIDATE_URL) !== false) {
                return $trimmed;
            }
            if (preg_match('/^\/(?:storage|uploads)\/[A-Za-z0-9_\/.-]+$/', $trimmed) && !str_contains($trimmed, '..')) {
                return $trimmed;
            }
            throw new InvalidArgumentException('Đường dẫn hình ảnh không hợp lệ.');
        }

        // Chỉ chấp nhận ảnh raster hợp lệ (chặn svg+xml/html/script)
        if (!preg_match('/^data:image\/(jpeg|jpg|png|webp|gif);base64,([A-Za-z0-9+\/=\r\n]+)$/i', $trimmed, $matches)) {
            throw new InvalidArgumentException('Định dạng ảnh tải lên không hợp lệ. Chỉ hỗ trợ JPG, PNG, WEBP hoặc GIF.');
        }

        $ext = strtolower($matches[1]);
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }

        $decoded = base64_decode($matches[2], true);
        if ($decoded === false || strlen($decoded) === 0) {
            throw new InvalidArgumentException('Dữ liệu hình ảnh base64 bị lỗi, không thể giải mã.');
        }

        if (strlen($decoded) > self::MAX_IMAGE_BYTES) {
            throw new InvalidArgumentException('Dung lượng hình ảnh vượt quá giới hạn tối đa 5MB.');
        }

        if (@getimagesizefromstring($decoded) === false) {
            throw new InvalidArgumentException('Tệp tải lên không phải là hình ảnh hợp lệ.');
        }

        $safeSubfolder = trim(preg_replace('/[^A-Za-z0-9_\/-]/', '', $subfolder) ?: 'products', '/');

        // 1. Ưu tiên Cloudinary Signed Upload (bền vững trên Render, không mất ảnh khi restart)
        $cloudName = trim((string) config('services.cloudinary.cloud_name', ''));
        $apiKey = trim((string) config('services.cloudinary.api_key', ''));
        $apiSecret = trim((string) config('services.cloudinary.api_secret', ''));

        if ($cloudName !== '' && $apiKey !== '' && $apiSecret !== '') {
            return self::uploadToCloudinary($trimmed, $cloudName, $apiKey, $apiSecret, $safeSubfolder);
        }

        // 2. Fallback lưu file vào Laravel disk `public` (storage/app/public/uploads/...)
        return self::storeOnPublicDisk($decoded, $ext, $safeSubfolder);
    }

    private static function uploadToCloudinary(
        string $dataUri,
        string $cloudName,
        string $apiKey,
        string $apiSecret,
        string $subfolder
    ): string {
        $baseFolder = trim((string) config('services.cloudinary.folder', 'camerahub'), '/');
        $folder = $baseFolder !== '' ? "{$baseFolder}/{$subfolder}" : $subfolder;
        $timestamp = time();

        // Chữ ký SHA-1 chuẩn Cloudinary API (các tham số sắp xếp theo thứ tự alphabet)
        $signaturePayload = "folder={$folder}&timestamp={$timestamp}{$apiSecret}";
        $signature = sha1($signaturePayload);

        try {
            $response = Http::asForm()
                ->timeout(25)
                ->post("https://api.cloudinary.com/v1_1/{$cloudName}/image/upload", [
                    'file' => $dataUri,
                    'api_key' => $apiKey,
                    'timestamp' => $timestamp,
                    'folder' => $folder,
                    'signature' => $signature,
                ]);

            if ($response->successful()) {
                $secureUrl = (string) ($response->json('secure_url') ?? '');
                if ($secureUrl !== '') {
                    return $secureUrl;
                }
            }

            Log::error('Cloudinary upload failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Cloudinary upload exception: ' . $e->getMessage());
        }

        throw new RuntimeException('Không thể tải hình ảnh lên Cloudinary. Vui lòng kiểm tra cấu hình hoặc thử lại sau.');
    }

    private static function storeOnPublicDisk(string $binary, string $ext, string $subfolder): string
    {
        $filename = 'prod_' . time() . '_' . Str::random(10) . '.' . $ext;
        $relativePath = "uploads/{$subfolder}/{$filename}";

        try {
            $written = Storage::disk('public')->put($relativePath, $binary);
            if ($written) {
                return '/storage/' . $relativePath;
            }
        } catch (\Throwable $e) {
            Log::error('Public disk image store failed: ' . $e->getMessage());
        }

        throw new RuntimeException('Không thể lưu tệp hình ảnh lên ổ đĩa lưu trữ công khai.');
    }
}
