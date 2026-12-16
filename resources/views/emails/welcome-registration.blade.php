@extends('emails.layout')

@section('content')
    <div style="text-align: center; margin-bottom: 24px;">
        <div style="display: inline-block; width: 60px; height: 60px; line-height: 60px; border-radius: 30px; background: #fff7ed; border: 2px solid #fed7aa; text-align: center; font-size: 28px; margin-bottom: 10px;">
            📷
        </div>
        <h2 style="font-size: 20px; font-weight: 800; color: #9a3412; margin: 0 0 6px 0;">CHÀO MỪNG THÀNH VIÊN MỚI!</h2>
        <p style="font-size: 13px; color: #c2410c; margin: 0;">Tài khoản CameraHub của bạn đã được kích hoạt thành công</p>
    </div>

    <p style="font-size: 14px; line-height: 1.6; color: #44443d; margin: 0 0 20px 0;">
        Xin chào <strong>{{ $fullName }}</strong>,<br>
        Cảm ơn bạn đã đăng ký tài khoản tại <strong>CameraHub</strong> - Hệ thống phân phối máy ảnh, ống kính và phụ kiện nhiếp ảnh chuyên nghiệp hàng đầu tại Việt Nam.
    </p>

    <!-- Account Info Box -->
    <div style="background-color: #faf6ee; border-radius: 14px; padding: 20px; margin-bottom: 24px; border: 1px solid #f2e3cd;">
        <div style="font-size: 12px; font-weight: 700; color: #e85d1b; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 12px;">THÔNG TIN TÀI KHOẢN CỦA BẠN</div>
        <table width="100%" border="0" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.9;">
            <tr>
                <td width="38%" style="color: #7a7a73;">Họ và tên:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $fullName }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Email đăng nhập:</td>
                <td style="color: #22221f; font-weight: 600; font-family: monospace;">{{ $toEmail }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Mã thành viên:</td>
                <td style="color: #e85d1b; font-weight: 800; font-family: monospace;">{{ $customerCode }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Thời gian kích hoạt:</td>
                <td style="color: #22221f;">{{ $registerTime }}</td>
            </tr>
        </table>
    </div>

    <!-- Member Privileges Box -->
    <div style="background-color: #f8fafc; border-radius: 12px; padding: 18px 20px; margin-bottom: 24px; border: 1px solid #e2e8f0; font-size: 13px; line-height: 1.7; color: #334155;">
        <div style="font-weight: 700; color: #0f172a; margin-bottom: 10px; font-size: 14px;">✨ Đặc Quyền Thành Viên CameraHub:</div>
        <div style="margin-bottom: 6px;">🎁 <strong>Ưu đãi thành viên:</strong> Tích lũy điểm thưởng và nhận mã voucher giảm giá định kỳ qua email.</div>
        <div style="margin-bottom: 6px;">🛡️ <strong>Bảo hành chính hãng VIP:</strong> Tra cứu bảo hành điện tử nhanh chóng 24/7 trực tiếp trên website.</div>
        <div style="margin-bottom: 6px;">🧼 <strong>Dịch vụ miễn phí:</strong> Miễn phí vệ sinh cảm biến và kiểm tra kỹ thuật máy ảnh trọn đời tại showroom.</div>
        <div>🚚 <strong>Giao hàng hỏa tốc:</strong> Vận chuyển nhanh qua đối tác Giao Hàng Nhanh (GHN) trên toàn quốc.</div>
    </div>

    <p style="font-size: 13px; color: #7a7a73; line-height: 1.6; margin: 20px 0 0 0; text-align: center;">
        Nếu bạn có bất kỳ câu hỏi nào về thiết bị hoặc chính sách, hãy liên hệ Hotline hỗ trợ: <strong style="color: #e85d1b;">1900-8888</strong>.
    </p>
@endsection
