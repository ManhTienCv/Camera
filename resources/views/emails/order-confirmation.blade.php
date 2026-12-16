@extends('emails.layout')

@section('content')
    <h2 style="font-size: 18px; font-weight: 700; color: #22221f; margin-top: 0;">Xin chào {{ $customerName }},</h2>
    <p style="font-size: 14px; line-height: 1.6; color: #5a5a52; margin: 0 0 20px 0;">
        Cảm ơn bạn đã tin tưởng lựa chọn thiết bị tại <strong>CameraHub</strong>! Đơn hàng của bạn đã được tiếp nhận thành công với thông tin chi tiết dưới đây:
    </p>

    <!-- Order Info Summary Box -->
    <div style="background-color: #faf6ee; border-radius: 12px; padding: 18px 20px; margin-bottom: 24px; border: 1px solid #f5ede0;">
        <table width="100%" border="0" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.8;">
            <tr>
                <td width="38%" style="color: #7a7a73; font-weight: 500;">Mã đơn hàng:</td>
                <td style="color: #e85d1b; font-weight: 800; font-family: monospace; font-size: 14px;">#{{ $orderCode }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73; font-weight: 500;">Người nhận:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $customerName }} ({{ $phone }})</td>
            </tr>
            <tr>
                <td style="color: #7a7a73; font-weight: 500;">Địa chỉ giao hàng:</td>
                <td style="color: #22221f;">{{ $shippingAddress }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73; font-weight: 500;">Phương thức:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $paymentMethodName }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73; font-weight: 500;">Đối tác vận chuyển:</td>
                <td style="color: #f97316; font-weight: 700;">Giao Hàng Nhanh (GHN Express)</td>
            </tr>
        </table>
    </div>

    <!-- Items Table -->
    <h3 style="font-size: 14px; font-weight: 700; color: #22221f; margin: 0 0 10px 0; text-transform: uppercase; letter-spacing: 0.5px;">Chi Tiết Sản Phẩm</h3>
    <table width="100%" border="0" cellpadding="0" cellspacing="0" style="margin-bottom: 20px;">
        <thead>
            <tr style="border-bottom: 2px solid #dec9a6;">
                <th align="left" style="padding-bottom: 8px; font-size: 12px; color: #7a7a73; font-weight: 600;">Sản phẩm</th>
                <th align="center" style="padding-bottom: 8px; font-size: 12px; color: #7a7a73; font-weight: 600; width: 60px;">SL</th>
                <th align="right" style="padding-bottom: 8px; font-size: 12px; color: #7a7a73; font-weight: 600; width: 110px;">Thành tiền</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $item)
                <tr>
                    <td style="padding: 12px 0; border-bottom: 1px solid #f5ede0; font-size: 13px; color: #22221f; font-weight: 600;">
                        {{ $item['name'] }}
                        <div style="font-size: 11px; color: #888; font-weight: normal; margin-top: 2px;">Đơn giá: {{ $item['priceFormatted'] }}</div>
                    </td>
                    <td style="padding: 12px 10px; border-bottom: 1px solid #f5ede0; font-size: 13px; color: #5a5a52; text-align: center;">
                        {{ $item['quantity'] }}
                    </td>
                    <td style="padding: 12px 0; border-bottom: 1px solid #f5ede0; font-size: 13px; color: #e85d1b; font-weight: 700; text-align: right;">
                        {{ $item['subtotalFormatted'] }}
                    </td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" style="padding-top: 15px; font-size: 15px; font-weight: 700; color: #22221f;">Tổng thanh toán:</td>
                <td align="right" style="padding-top: 15px; font-size: 18px; font-weight: 800; color: #e85d1b;">{{ $totalAmountFormatted }}</td>
            </tr>
        </tfoot>
    </table>

    <p style="font-size: 13px; color: #7a7a73; line-height: 1.6; margin: 25px 0 0 0; padding-top: 15px; border-top: 1px solid #f5ede0;">
        Chúng tôi sẽ thông báo cho bạn ngay khi kiện hàng được bàn giao cho đối tác vận chuyển GHN Express. Mọi thắc mắc xin liên hệ Hotline: <strong>1900-8888</strong>.
    </p>
@endsection
