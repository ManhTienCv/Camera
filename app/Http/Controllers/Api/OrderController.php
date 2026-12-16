<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiBusinessException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OrderCheckoutService;
use App\Services\OrderFormatter;
use App\Services\OrderLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function __construct(
        protected OrderFormatter $formatter,
        protected OrderCheckoutService $checkoutService,
        protected OrderLifecycleService $lifecycleService
    ) {
    }

    /**
     * Xác định người dùng đang thực hiện request (Middleware user, Session hoặc Bearer Token)
     */
    protected function resolveCurrentUser(Request $request): ?User
    {
        if ($request->user() instanceof User) {
            return $request->user();
        }

        if (Auth::check() && Auth::user() instanceof User) {
            return Auth::user();
        }

        $authHeader = $request->header('Authorization');
        if ($authHeader && Str::startsWith($authHeader, 'Bearer ')) {
            return User::resolveByToken(Str::substr($authHeader, 7));
        }

        return null;
    }

    public function store(Request $request): JsonResponse
    {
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

        try {
            $order = $this->checkoutService->checkout(
                $request->all(),
                $this->resolveCurrentUser($request),
                (string) $sessionId
            );

            return response()->json($this->formatter->formatOrder($order, true), 201);
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }

    public function show(Request $request, $id): JsonResponse
    {
        $sessionId = $request->header('X-Session-ID') ?: $request->input('session_id');
        $verifyKey = $request->filled('verify_key') ? (string) $request->input('verify_key') : null;

        try {
            $orderData = $this->lifecycleService->getOrderForViewer(
                $id,
                $this->resolveCurrentUser($request),
                $sessionId ? (string) $sessionId : null,
                $verifyKey
            );

            return response()->json($orderData);
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $orders = $this->lifecycleService->listAllOrdersForAdmin($this->resolveCurrentUser($request));

            return response()->json($orders);
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }

    public function updateStatus(Request $request, $id): JsonResponse
    {
        $request->validate([
            'status' => 'required|string',
        ]);

        try {
            $result = $this->lifecycleService->updateStatus(
                $id,
                (string) $request->input('status'),
                (string) $request->input('reason', 'Admin cập nhật hủy đơn'),
                $this->resolveCurrentUser($request)
            );

            return response()->json($result);
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }

    public function notifyTransfer(Request $request, $id): JsonResponse
    {
        try {
            $result = $this->lifecycleService->notifyTransfer($id, $this->resolveCurrentUser($request));

            return response()->json($result);
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }

    public function confirmPayment(Request $request, $id): JsonResponse
    {
        try {
            $result = $this->lifecycleService->confirmPayment($id, $this->resolveCurrentUser($request));

            return response()->json($result);
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }

    public function cancelOrder(Request $request, $id): JsonResponse
    {
        $currentUser = $this->resolveCurrentUser($request);
        $sessionId = $request->header('X-Session-ID') ?: $request->input('session_id');
        $verifyKey = $request->filled('verify_key') ? (string) $request->input('verify_key') : null;

        try {
            $prepared = $this->lifecycleService->prepareCancel(
                $id,
                $currentUser,
                $sessionId ? (string) $sessionId : null,
                $verifyKey
            );
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }

        if ($prepared['requires_bank_info']) {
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

        $reason = $request->filled('reason') ? trim((string) $request->input('reason')) : 'Khách hàng yêu cầu hủy đơn';

        try {
            $result = $this->lifecycleService->cancelOrder(
                $prepared['order'],
                $reason,
                [
                    'bank_name' => $request->input('bank_name'),
                    'bank_account_number' => $request->input('bank_account_number'),
                    'bank_account_holder' => $request->input('bank_account_holder'),
                ],
                $currentUser
            );

            return response()->json($result);
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }

    public function requestReturn(Request $request, $id): JsonResponse
    {
        $currentUser = $this->resolveCurrentUser($request);
        $sessionId = $request->header('X-Session-ID') ?: $request->input('session_id');

        try {
            $order = $this->lifecycleService->prepareReturn(
                $id,
                $currentUser,
                $sessionId ? (string) $sessionId : null
            );
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }

        $validated = $request->validate([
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

        try {
            $result = $this->lifecycleService->requestReturn($order, $validated);

            return response()->json($result);
        } catch (ApiBusinessException $e) {
            return response()->json($e->payload(), $e->statusCode());
        }
    }
}
