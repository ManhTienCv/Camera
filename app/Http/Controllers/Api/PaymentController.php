<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiBusinessException;
use App\Http\Controllers\Controller;
use App\Services\MomoPaymentFlowService;
use App\Services\VietQrPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function __construct(
        protected MomoPaymentFlowService $momoFlowService,
        protected VietQrPaymentService $vietQrService
    ) {
    }

    /**
     * 1. Khởi tạo giao dịch thanh toán MoMo (lần đầu)
     */
    public function createMomoPayment(Request $request): JsonResponse
    {
        $request->validate([
            'order_id' => 'required',
            'redirect_url' => 'nullable|string',
        ]);

        $redirectUrl = (string) ($request->input('redirect_url') ?: url('/payment/momo/callback'));

        try {
            return response()->json(
                $this->momoFlowService->createPayment($request->input('order_id'), $redirectUrl)
            );
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }

    /**
     * 2. Thanh toán lại bằng MoMo (Pay Again)
     */
    public function payAgain(Request $request, $orderId): JsonResponse
    {
        $redirectUrl = (string) ($request->input('redirect_url') ?: url('/payment/momo/callback'));

        try {
            return response()->json(
                $this->momoFlowService->payAgain($orderId, $redirectUrl)
            );
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }

    /**
     * 3. Webhook IPN nhận từ MoMo server
     */
    public function handleMomoIpn(Request $request): JsonResponse
    {
        try {
            return response()->json(
                $this->momoFlowService->handleIpn($request->all()),
                200
            );
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }

    /**
     * 4. Callback khi khách thanh toán xong quay về Website
     */
    public function handleMomoCallback(Request $request): RedirectResponse
    {
        $redirectUrl = $this->momoFlowService->handleCallback(
            $request->all(),
            (string) $request->getHost()
        );

        return redirect($redirectUrl);
    }

    /**
     * 5. Webhook tiếp nhận thanh toán tự động VietQR (Fail-closed hash_equals)
     */
    public function handleVietqrWebhook(Request $request): JsonResponse
    {
        $providedSecret = $this->vietQrService->extractWebhookSecret(
            $request->header('X-Webhook-Secret'),
            $request->header('Authorization')
        );

        try {
            return response()->json(
                $this->vietQrService->handleWebhook($providedSecret, $request->all(), $request->ip())
            );
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }

    /**
     * 6. Kiểm tra trạng thái thanh toán đơn hàng realtime
     */
    public function checkPaymentStatus($id): JsonResponse
    {
        return response()->json(
            $this->momoFlowService->checkPaymentStatus($id)
        );
    }

    /**
     * 7. Giả lập thanh toán MoMo nội bộ (Khóa cứng HTTP 403 trên Production)
     */
    public function simulateMomoPayment(Request $request): JsonResponse
    {
        if (app()->isProduction()) {
            return response()->json([
                'success' => false,
                'message' => 'Chức năng giả lập thanh toán MoMo đã bị vô hiệu hóa trên môi trường Production.',
            ], 403);
        }

        $request->validate([
            'order_id' => 'required',
            'payment_type' => 'nullable|string', // qr, atm, intl
            'bank_code' => 'nullable|string',
            'card_number' => 'nullable|string',
            'card_holder' => 'nullable|string',
        ]);

        try {
            return response()->json(
                $this->momoFlowService->simulatePayment($request->all())
            );
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }
}
