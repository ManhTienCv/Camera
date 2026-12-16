<?php

namespace App\Services;

use App\Models\Order;

class OrderFormatter
{
    /**
     * Che mờ tên khách hàng (Nguyễn Văn Nam -> Nguyễn *** Nam)
     */
    public function maskName(?string $name): string
    {
        if (empty($name)) {
            return 'Khách hàng';
        }

        $parts = preg_split('/\s+/', trim($name));
        if (count($parts) <= 1) {
            $len = mb_strlen($name);
            if ($len <= 2) {
                return mb_substr($name, 0, 1) . '*';
            }
            return mb_substr($name, 0, 1) . '***' . mb_substr($name, -1);
        }

        $first = array_shift($parts);
        $last = array_pop($parts);

        return $first . ' *** ' . $last;
    }

    /**
     * Che mờ số điện thoại (0912345678 -> 091****678)
     */
    public function maskPhone(?string $phone): string
    {
        if (empty($phone)) {
            return '09******';
        }

        $cleaned = preg_replace('/[^\d+]/', '', $phone);
        if (strlen($cleaned) < 6) {
            return substr($cleaned, 0, 2) . '****';
        }

        return substr($cleaned, 0, 3) . '****' . substr($cleaned, -3);
    }

    /**
     * Che mờ email (customer@gmail.com -> cu***@gmail.com)
     */
    public function maskEmail(?string $email): string
    {
        if (empty($email) || !str_contains($email, '@')) {
            return '***@***.com';
        }

        [$local, $domain] = explode('@', $email, 2);
        $maskedLocal = strlen($local) <= 2 ? substr($local, 0, 1) . '***' : substr($local, 0, 2) . '***';

        return $maskedLocal . '@' . $domain;
    }

    /**
     * Định dạng dữ liệu đơn hàng (áp dụng kiểm tra quyền sở hữu & PII Masking)
     *
     * @return array<string, mixed>
     */
    public function formatOrder(Order $order, bool $isAuthorized = true): array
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
            'items' => $order->items->map(function ($item) {
                return [
                    'product_id' => (string) $item->product_id,
                    'name' => $item->name,
                    'price' => (float) $item->price,
                    'quantity' => (int) $item->quantity,
                    'image_url' => $item->image_url ?? '',
                ];
            })->toArray(),
        ];
    }
}
