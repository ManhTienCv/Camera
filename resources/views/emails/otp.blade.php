@extends('emails.layout')

@section('content')
    <h2 style="font-size: 18px; font-weight: 700; color: #22221f; margin-top: 0;">Xin chào {{ $fullName }},</h2>

    @if($purpose === 'change_email')
        <p style="font-size: 14px; line-height: 1.6; color: #5a5a52; margin: 0 0 20px 0;">
            Hệ thống nhận được yêu cầu cập nhật địa chỉ email đăng nhập tài khoản của bạn tại <strong>CameraHub</strong> sang địa chỉ <strong>{{ $targetEmail }}</strong>.
        </p>
    @elseif($purpose === 'forgot_password')
        <p style="font-size: 14px; line-height: 1.6; color: #5a5a52; margin: 0 0 20px 0;">
            Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản <strong>CameraHub</strong> liên kết với địa chỉ email <strong>{{ $targetEmail }}</strong>.
        </p>
    @else
        <p style="font-size: 14px; line-height: 1.6; color: #5a5a52; margin: 0 0 20px 0;">
            Cảm ơn bạn đã đăng ký tài khoản thành viên tại <strong>CameraHub</strong>. Để hoàn tất quy trình bảo mật và kích hoạt tài khoản, vui lòng sử dụng mã OTP xác thực dưới đây:
        </p>
    @endif

    <!-- OTP Box -->
    <div style="background: #faf6ee; border: 2px dashed #f17a35; border-radius: 12px; padding: 20px; text-align: center; margin: 25px 0;">
        <div style="font-size: 11px; font-weight: 700; color: #e85d1b; text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 6px;">{{ $otpLabel }}</div>
        <div style="font-size: 34px; font-weight: 800; letter-spacing: 10px; color: #151513; font-family: 'Courier New', Courier, monospace;">{{ $otp }}</div>
        <div style="font-size: 12px; color: #7a7a73; margin-top: 8px;">{{ $expiryText }} <strong>5 phút</strong></div>
    </div>

    <p style="font-size: 13px; color: #7a7a73; line-height: 1.6; margin-bottom: 0;">
        🔒 <em>{{ $securityNote }}</em>
    </p>
@endsection
