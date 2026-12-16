@extends('emails.layout')

@section('content')
    <div style="text-align: center; margin-bottom: 24px;">
        <div style="display: inline-block; width: 56px; height: 56px; line-height: 56px; border-radius: 28px; background: #fff7ed; border: 2px solid #fed7aa; text-align: center; font-size: 26px; margin-bottom: 10px;">
            🔔
        </div>
        <h2 style="font-size: 19px; font-weight: 800; color: #9a3412; margin: 0 0 6px 0;">THÔNG BÁO ĐƠN HÀNG MỚI</h2>
        <p style="font-size: 13px; color: #c2410c; margin: 0;">Khách hàng vừa hoàn tất đặt mua đơn hàng trên hệ thống</p>
    </div>

    <p style="font-size: 14px; line-height: 1.6; color: #44443d; margin: 0 0 20px 0;">
        Kính gửi <strong>Ban Quản Trị CameraHub</strong>,<br>
        Hệ thống ghi nhận đơn hàng mới mã <strong>#{{ $orderCode }}</strong> vừa được tạo thành công với thông tin chi tiết dưới đây:
    </p>

    <!-- Order Details Box -->
    <div style="background-color: #faf6ee; border-radius: 14px; padding: 20px; margin-bottom: 24px; border: 1px solid #f2e3cd;">
        <div style="font-size: 12px; font-weight: 700; color: #e85d1b; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 12px;">THÔNG TIN ĐƠN HÀNG &amp; KHÁCH HÀNG</div>
        <table width="100%" border="0" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.9;">
            <tr>
                <td width="38%" style="color: #7a7a73;">Mã đơn hàng:</td>
                <td style="color: #e85d1b; font-weight: 800; font-family: monospace; font-size: 14px;">#{{ $orderCode }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Thời gian đặt:</td>
                <td style="color: #22221f;">{{ $orderTime }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Khách hàng:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $customerName }} ({{ $customerPhone }})</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Email khách:</td>
                <td style="color: #2563eb;">{{ $customerEmail }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Địa chỉ nhận hàng:</td>
                <td style="color: #22221f;">{{ $shippingAddress }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Phương thức thanh toán:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $paymentMethodName }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Trạng thái thanh toán:</td>
                <td>
                    @if($isPaid)
                        <span style="color: #059669; font-weight: 700;">ĐÃ THANH TOÁN</span>
                    @else
                        <span style="color: #d97706; font-weight: 700;">CHỜ THANH TOÁN (COD / PENDING)</span>
                    @endif
                </td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Tổng giá trị đơn:</td>
                <td style="color: #e85d1b; font-weight: 800; font-size: 16px;">{{ $totalAmountFormatted }}</td>
            </tr>
        </table>
    </div>

    <!-- Items Table -->
    <h3 style="font-size: 13px; font-weight: 700; color: #22221f; margin: 0 0 8px 0; text-transform: uppercase;">Chi Tiết Sản Phẩm Đặt Mua</h3>
    <table width="100%" border="0" cellpadding="0" cellspacing="0" style="margin-bottom: 22px;">
        <thead>
            <tr style="border-bottom: 2px solid #dec9a6;">
                <th align="left" style="padding-bottom: 6px; font-size: 12px; color: #7a7a73; font-weight: 600;">Sản phẩm</th>
                <th align="center" style="padding-bottom: 6px; font-size: 12px; color: #7a7a73; font-weight: 600; width: 50px;">SL</th>
                <th align="right" style="padding-bottom: 6px; font-size: 12px; color: #7a7a73; font-weight: 600; width: 110px;">Thành tiền</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $item)
                <tr>
                    <td style="padding: 10px 0; border-bottom: 1px solid #f5ede0; font-size: 13px; color: #22221f;">
                        <strong>{{ $item['name'] }}</strong>
                        <div style="font-size: 11px; color: #888;">Đơn giá: {{ $item['priceFormatted'] }}</div>
                    </td>
                    <td style="padding: 10px 10px; border-bottom: 1px solid #f5ede0; font-size: 13px; color: #5a5a52; text-align: center;">
                        x{{ $item['quantity'] }}
                    </td>
                    <td style="padding: 10px 0; border-bottom: 1px solid #f5ede0; font-size: 13px; color: #e85d1b; font-weight: 700; text-align: right;">
                        {{ $item['subtotalFormatted'] }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
