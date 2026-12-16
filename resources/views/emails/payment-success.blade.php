@extends('emails.layout')

@section('content')
    <div style="text-align: center; margin-bottom: 24px;">
        <div style="display: inline-block; width: 56px; height: 56px; line-height: 56px; border-radius: 28px; background: #ecfdf5; border: 2px solid #a7f3d0; text-align: center; font-size: 26px; margin-bottom: 10px;">
            ✅
        </div>
        <h2 style="font-size: 20px; font-weight: 800; color: #065f46; margin: 0 0 6px 0;">XÁC NHẬN THANH TOÁN THÀNH CÔNG</h2>
        <p style="font-size: 13px; color: #047857; margin: 0;">Giao dịch đối soát thành công • Đơn hàng đã được duyệt đóng gói</p>
    </div>

    <p style="font-size: 14px; line-height: 1.6; color: #44443d; margin: 0 0 20px 0;">
        Xin chào <strong>{{ $customerName }}</strong>, CameraHub xin thông báo đơn hàng <strong>#{{ $orderCode }}</strong> của bạn đã được xác nhận thanh toán thành công số tiền <strong>{{ $totalAmountFormatted }}</strong>! Kho hàng của chúng tôi đang tiến hành kiểm tra kỹ thuật, dán tem bảo hành và đóng gói chống sốc chuyên dụng để chuẩn bị bàn giao cho <strong>Giao Hàng Nhanh (GHN Express)</strong>.
    </p>

    <!-- Payment Receipt Box -->
    <div style="background-color: #faf6ee; border-radius: 14px; padding: 20px; margin-bottom: 24px; border: 1px solid #f2e3cd;">
        <table width="100%" border="0" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.9;">
            <tr>
                <td width="42%" style="color: #7a7a73;">Mã đơn hàng:</td>
                <td style="color: #e85d1b; font-weight: 800; font-family: monospace; font-size: 14px;">#{{ $orderCode }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Trạng thái thanh toán:</td>
                <td><span style="display: inline-block; padding: 3px 9px; border-radius: 6px; background-color: #ecfdf5; color: #059669; font-weight: 700; font-size: 11px; border: 1px solid #a7f3d0;">✓ ĐÃ THANH TOÁN THÀNH CÔNG</span></td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Số tiền đã thanh toán:</td>
                <td style="color: #059669; font-weight: 800; font-size: 15px;">{{ $totalAmountFormatted }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Phương thức:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $paymentMethodName }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Thời gian xác nhận:</td>
                <td style="color: #22221f;">{{ $paidTime }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Người nhận:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $customerName }} ({{ $phone }})</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Địa chỉ giao hàng:</td>
                <td style="color: #22221f;">{{ $shippingAddress }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Đối tác vận chuyển:</td>
                <td style="color: #f97316; font-weight: 700;">Giao Hàng Nhanh (GHN Express)</td>
            </tr>
        </table>
    </div>

    <!-- Items Table -->
    <h3 style="font-size: 14px; font-weight: 700; color: #22221f; margin: 0 0 10px 0; text-transform: uppercase; letter-spacing: 0.5px;">Thiết Bị Trong Kiện Hàng</h3>
    <table width="100%" border="0" cellpadding="0" cellspacing="0" style="margin-bottom: 20px;">
        <thead>
            <tr style="border-bottom: 2px solid #dec9a6;">
                <th align="left" style="padding-bottom: 8px; font-size: 12px; color: #7a7a73; font-weight: 600;">Sản phẩm</th>
                <th align="center" style="padding-bottom: 8px; font-size: 12px; color: #7a7a73; font-weight: 600; width: 50px;">SL</th>
                <th align="right" style="padding-bottom: 8px; font-size: 12px; color: #7a7a73; font-weight: 600; width: 110px;">Thành tiền</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $item)
                <tr>
                    <td style="padding: 12px 0; border-bottom: 1px solid #f5ede0; font-size: 13px; color: #22221f; font-weight: 600;">
                        <span style="display: block; font-size: 13px; font-weight: 600; color: #151513;">{{ $item['name'] }}</span>
                        <span style="font-size: 11px; color: #888; font-weight: normal;">Đơn giá: {{ $item['priceFormatted'] }}</span>
                    </td>
                    <td style="padding: 12px 10px; border-bottom: 1px solid #f5ede0; font-size: 13px; color: #5a5a52; text-align: center;">
                        x{{ $item['quantity'] }}
                    </td>
                    <td style="padding: 12px 0; border-bottom: 1px solid #f5ede0; font-size: 13px; color: #059669; font-weight: 700; text-align: right;">
                        {{ $item['subtotalFormatted'] }}
                    </td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" style="padding-top: 15px; font-size: 14px; font-weight: 700; color: #22221f;">Tổng tiền đã thanh toán:</td>
                <td align="right" style="padding-top: 15px; font-size: 17px; font-weight: 800; color: #059669;">{{ $totalAmountFormatted }}</td>
            </tr>
        </tfoot>
    </table>

    <!-- Reassurance Commitments -->
    <div style="background-color: #f8fafc; border-radius: 12px; padding: 16px 18px; margin: 25px 0 0 0; border: 1px solid #e2e8f0; font-size: 12px; color: #475569; line-height: 1.6;">
        <div style="font-weight: 700; color: #0f172a; margin-bottom: 6px; font-size: 13px;">🛡️ Cam Kết Dịch Vụ &amp; Bảo Vệ Khách Hàng:</div>
        <div style="margin-bottom: 4px;">• <strong>Bảo hiểm 100%:</strong> Toàn bộ thiết bị máy ảnh và ống kính được bảo hiểm giá trị cao trong suốt quá trình vận chuyển.</div>
        <div style="margin-bottom: 4px;">• <strong>Đóng gói chuyên dụng:</strong> Chèn xốp bóng khí 3 lớp chống sốc, niêm phong tem chống bóc mở trước khi gửi.</div>
        <div>• <strong>Theo dõi hành trình:</strong> Khi bưu tá GHN nhận kiện hàng, bạn có thể tra cứu mã vận đơn trực tiếp tại trang web CameraHub.</div>
    </div>

    <p style="font-size: 13px; color: #7a7a73; line-height: 1.6; margin: 20px 0 0 0; text-align: center;">
        Cần hỗ trợ gấp? Gọi ngay Hotline miễn phí: <strong style="color: #e85d1b;">1900-8888</strong> (08:30 - 21:30 hàng ngày).
    </p>
@endsection
