<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    /**
     * GET /api/v1/settings (Công khai — chỉ trả danh sách cấu hình hiển thị an toàn, không lộ secret)
     */
    public function index()
    {
        return response()->json(StoreSetting::getAllPublic());
    }

    /**
     * PUT /api/v1/admin/settings (Admin-only — lưu cài đặt cửa hàng vào MySQL)
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'storeName' => 'sometimes|string|max:150',
            'phone' => 'sometimes|string|max:50',
            'email' => 'sometimes|email|max:150',
            'address' => 'sometimes|string|max:300',
            'businessHours' => 'sometimes|string|max:150',
            'socialFacebook' => 'sometimes|nullable|string|max:255',
            'socialYoutube' => 'sometimes|nullable|string|max:255',
            'socialZalo' => 'sometimes|nullable|string|max:255',

            'shippingFee' => 'sometimes|numeric|min:0|max:10000000',
            'freeShippingThreshold' => 'sometimes|numeric|min:0|max:500000000',
            'ghnShopId' => 'sometimes|nullable|string|max:50',
            'ghnDefaultWardCode' => 'sometimes|nullable|string|max:50',

            'bankId' => 'sometimes|string|max:50',
            'bankName' => 'sometimes|string|max:100',
            'bankFullName' => 'sometimes|string|max:200',
            'bankAccountNumber' => 'sometimes|string|max:50',
            'bankAccountName' => 'sometimes|string|max:150',
            'isCodEnabled' => 'sometimes|boolean',
            'isVietQrEnabled' => 'sometimes|boolean',
            'isMomoEnabled' => 'sometimes|boolean',
            'momoEnvironment' => 'sometimes|in:sandbox,production',

            'returnPolicy' => 'sometimes|string|max:2000',
            'maintenanceMode' => 'sometimes|boolean',
        ]);

        if (isset($validated['shippingFee'])) {
            $validated['shippingFee'] = (float) $validated['shippingFee'];
        }
        if (isset($validated['freeShippingThreshold'])) {
            $validated['freeShippingThreshold'] = (float) $validated['freeShippingThreshold'];
        }

        $saved = StoreSetting::upsertMany($validated);

        return response()->json([
            'message' => 'Đã lưu cấu hình cửa hàng vào cơ sở dữ liệu thành công!',
            'settings' => $saved,
        ]);
    }
}
