@extends('emails.layout')

@section('content')
    <div style="background-color: #faf6ee; border-left: 4px solid {{ $statusColor }}; border-radius: 8px; padding: 14px 18px; margin-bottom: 22px;">
        <div style="font-size: 11px; font-weight: 700; color: {{ $statusColor }}; text-transform: uppercase; letter-spacing: 1px;">{{ $statusStep }}</div>
        <div style="font-size: 16px; font-weight: 700; color: #151513; margin-top: 4px;">{{ $statusTitle }}</div>
    </div>

    <p style="font-size: 14px; line-height: 1.6; color: #44443d; margin: 0 0 20px 0;">
        Xin chào <strong>{{ $customerName }}</strong>,<br>
        @if($newStatus === 'processing')
            Đơn hàng của bạn đã được chuyển cho đội ngũ kỹ thuật kho tại CameraHub. Chúng tôi đang tiến hành kiểm tra cảm biến, phụ kiện kèm theo, dán tem bảo hành điện tử và bọc xốp chống sốc 3 lớp chuyên dụng trước khi bàn giao cho đơn vị vận chuyển.
        @elseif($newStatus === 'shipping')
            Kiện hàng của bạn đã được xuất kho và bàn giao thành công cho bưu tá <strong>Giao Hàng Nhanh (GHN Express)</strong>. Bưu tá sẽ liên hệ với bạn trước khi giao hàng qua số điện thoại <strong>{{ $phone }}</strong>.
        @elseif($newStatus === 'completed' || $newStatus === 'delivered')
            CameraHub xác nhận bạn đã nhận được kiện hàng thành công! Cảm ơn bạn đã lựa chọn tin tưởng CameraHub. Toàn bộ thiết bị máy ảnh trong đơn hàng của bạn đã được tự động kích hoạt bảo hành điện tử chính hãng.
        @elseif($newStatus === 'cancelled')
            Đơn hàng của bạn tại CameraHub đã được hủy trên hệ thống.
            @if(!empty($reason))
                Lý do: <em>{{ $reason }}</em>.
            @endif
            Toàn bộ số lượng sản phẩm trong đơn đã được hoàn trả về kho. Nếu bạn đã thanh toán trực tuyến trước đó, bộ phận kế toán sẽ tiến hành đối soát và hoàn tiền vào tài khoản ngân hàng của bạn.
        @else
            Đơn hàng của bạn đã được cập nhật sang trạng thái: <strong>{{ strtoupper($newStatus) }}</strong>.
            @if(!empty($reason))
                Ghi chú: <em>{{ $reason }}</em>.
            @endif
        @endif
    </p>

    <!-- Order Details Box -->
    <div style="background-color: #faf6ee; border-radius: 12px; padding: 18px 20px; margin-bottom: 22px; border: 1px solid #f5ede0;">
        <table width="100%" border="0" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.8;">
            <tr>
                <td width="40%" style="color: #7a7a73;">Mã đơn hàng:</td>
                <td style="color: #e85d1b; font-weight: 800; font-family: monospace; font-size: 14px;">#{{ $orderCode }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Người nhận:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $customerName }} ({{ $phone }})</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Địa chỉ nhận hàng:</td>
                <td style="color: #22221f;">{{ $shippingAddress }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Đơn vị vận chuyển:</td>
                <td style="color: #f97316; font-weight: 700;">Giao Hàng Nhanh (GHN Express)</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Mã vận đơn GHN:</td>
                <td style="font-family: monospace; font-weight: 700; color: #2563eb;">{{ $trackingCode }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Tổng thanh toán:</td>
                <td style="color: #e85d1b; font-weight: 800; font-size: 15px;">{{ $totalAmountFormatted }}</td>
            </tr>
        </table>
    </div>

    <!-- Items Table -->
    <h3 style="font-size: 13px; font-weight: 700; color: #22221f; margin: 0 0 8px 0; text-transform: uppercase;">Sản Phẩm Trong Đơn Hàng</h3>
    <table width="100%" border="0" cellpadding="0" cellspacing="0" style="margin-bottom: 20px;">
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

    <p style="font-size: 13px; color: #7a7a73; line-height: 1.6; margin: 20px 0 0 0; text-align: center; border-top: 1px solid #f5ede0; padding-top: 15px;">
        Cần hỗ trợ về hành trình đơn hàng? Vui lòng liên hệ Hotline: <strong style="color: #e85d1b;">1900-8888</strong>.
    </p>
@endsection
