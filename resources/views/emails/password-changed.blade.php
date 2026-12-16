@extends('emails.layout')

@section('content')
    <div style="text-align: center; margin-bottom: 24px;">
        <div style="display: inline-block; width: 56px; height: 56px; line-height: 56px; border-radius: 28px; background: #eff6ff; border: 2px solid #bfdbfe; text-align: center; font-size: 26px; margin-bottom: 10px;">
            🔒
        </div>
        <h2 style="font-size: 19px; font-weight: 800; color: #1e40af; margin: 0 0 6px 0;">ĐỔI MẬT KHẨU THÀNH CÔNG</h2>
        <p style="font-size: 13px; color: #2563eb; margin: 0;">Mật khẩu tài khoản CameraHub vừa được cập nhật mới</p>
    </div>

    <p style="font-size: 14px; line-height: 1.6; color: #44443d; margin: 0 0 20px 0;">
        Xin chào <strong>{{ $fullName }}</strong>,<br>
        Hệ thống bảo mật CameraHub thông báo mật khẩu của tài khoản <strong>{{ $toEmail }}</strong> vừa được thay đổi thành công vào lúc <strong>{{ $changedTime }}</strong>.
    </p>

    <!-- Audit Box -->
    <div style="background-color: #faf6ee; border-radius: 14px; padding: 20px; margin-bottom: 24px; border: 1px solid #f2e3cd;">
        <table width="100%" border="0" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.9;">
            <tr>
                <td width="38%" style="color: #7a7a73;">Thời gian thực hiện:</td>
                <td style="color: #22221f; font-weight: 700;">{{ $changedTime }}</td>
            </tr>
            <tr>
                <td width="38%" style="color: #7a7a73;">Địa chỉ IP:</td>
                <td style="color: #2563eb; font-weight: 700; font-family: monospace;">{{ $clientIp }}</td>
            </tr>
            <tr>
                <td width="38%" style="color: #7a7a73;">Thiết bị &amp; Trình duyệt:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $device }}</td>
            </tr>
        </table>
    </div>

    <!-- Security Warnings -->
    <div style="background-color: #fff1f2; border-radius: 12px; padding: 16px 18px; margin-bottom: 20px; border: 1px solid #fecdd3; font-size: 12px; color: #881337; line-height: 1.6;">
        <div style="font-weight: 700; color: #9f1239; margin-bottom: 6px; font-size: 13px;">🛡️ Đây có phải là thao tác của bạn không?</div>
        <div style="margin-bottom: 4px;">• <strong>Nếu là bạn thực hiện:</strong> Bạn có thể hoàn toàn yên tâm và bỏ qua email này.</div>
        <div>• <strong>Nếu bạn KHÔNG đổi mật khẩu:</strong> Tài khoản của bạn có thể đã bị chiếm quyền truy cập trái phép! Hãy lập tức sử dụng tính năng <strong>Quên Mật Khẩu</strong> để thiết lập lại mật khẩu mới hoặc liên hệ ngay Hotline khẩn cấp: <strong style="color: #e11d48;">1900-8888</strong>.</div>
    </div>
@endsection
