@extends('emails.layout')

@section('content')
    <div style="text-align: center; margin-bottom: 24px;">
        <div style="display: inline-block; width: 56px; height: 56px; line-height: 56px; border-radius: 28px; background: #eff6ff; border: 2px solid #bfdbfe; text-align: center; font-size: 26px; margin-bottom: 10px;">
            🔐
        </div>
        <h2 style="font-size: 19px; font-weight: 800; color: #1e40af; margin: 0 0 6px 0;">THÔNG BÁO ĐĂNG NHẬP MỚI</h2>
        <p style="font-size: 13px; color: #2563eb; margin: 0;">Ghi nhận phiên đăng nhập thành công vào tài khoản</p>
    </div>

    <p style="font-size: 14px; line-height: 1.6; color: #44443d; margin: 0 0 20px 0;">
        Xin chào <strong>{{ $fullName }}</strong>,<br>
        Hệ thống bảo mật CameraHub ghi nhận tài khoản của bạn (<strong>{{ $toEmail }}</strong>) vừa được đăng nhập thành công với thông tin chi tiết dưới đây:
    </p>

    <!-- Login Details Box -->
    <div style="background-color: #faf6ee; border-radius: 14px; padding: 20px; margin-bottom: 24px; border: 1px solid #f2e3cd;">
        <table width="100%" border="0" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.9;">
            <tr>
                <td width="38%" style="color: #7a7a73;">Thời gian đăng nhập:</td>
                <td style="color: #22221f; font-weight: 700;">{{ $loginTime }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Địa chỉ IP:</td>
                <td style="color: #2563eb; font-weight: 700; font-family: monospace;">{{ $clientIp }}</td>
            </tr>
            <tr>
                <td style="color: #7a7a73;">Thiết bị &amp; Trình duyệt:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $device }}</td>
            </tr>
        </table>
    </div>

    <!-- Security Notice Box -->
    <div style="background-color: #f8fafc; border-radius: 12px; padding: 16px 18px; margin-bottom: 20px; border: 1px solid #e2e8f0; font-size: 12px; color: #475569; line-height: 1.6;">
        <div style="font-weight: 700; color: #0f172a; margin-bottom: 6px; font-size: 13px;">🛡️ Đây có phải là bạn không?</div>
        <div style="margin-bottom: 4px;">• <strong>Nếu là bạn:</strong> Bạn có thể hoàn toàn yên tâm tiếp tục trải nghiệm và bỏ qua email này.</div>
        <div>• <strong>Nếu KHÔNG PHẢI bạn:</strong> Tài khoản của bạn có thể đã bị lộ mật khẩu. Vui lòng truy cập tính năng <strong>Quên mật khẩu</strong> trên website để đặt lại mật khẩu mới ngay lập tức hoặc liên hệ Hotline: <strong style="color: #e85d1b;">1900-8888</strong>.</div>
    </div>
@endsection
