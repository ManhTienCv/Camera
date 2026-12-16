@extends('emails.layout')

@section('content')
    <div style="text-align: center; margin-bottom: 24px;">
        <div style="display: inline-block; width: 56px; height: 56px; line-height: 56px; border-radius: 28px; background: #ecfdf5; border: 2px solid #a7f3d0; text-align: center; font-size: 26px; margin-bottom: 10px;">
            💸
        </div>
        <h2 style="font-size: 20px; font-weight: 800; color: #065f46; margin: 0 0 6px 0;">HOÀN TIỀN THÀNH CÔNG</h2>
        <p style="font-size: 13px; color: #047857; margin: 0;">Giao dịch hoàn tiền cho đơn hàng #{{ $orderCode }} đã hoàn tất</p>
    </div>

    <p style="font-size: 14px; line-height: 1.6; color: #44443d; margin: 0 0 20px 0;">
        Xin chào <strong>{{ $customerName }}</strong>,<br>
        Bộ phận kế toán CameraHub thông báo đã thực hiện lệnh hoàn trả số tiền <strong>{{ $totalAmountFormatted }}</strong> vào tài khoản ngân hàng của bạn theo yêu cầu hủy đơn hàng <strong>#{{ $orderCode }}</strong>.
    </p>

    <!-- Refund Receipt Box -->
    <div style="background-color: #faf6ee; border-radius: 14px; padding: 20px; margin-bottom: 24px; border: 1px solid #f2e3cd;">
        <div style="font-size: 12px; font-weight: 700; color: #059669; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 12px;">CHI TIẾT GIAO DỊCH HOÀN TIỀN</div>
        <table width="100%" border="0" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.9;">
            <tr>
                <td width="40%" style="color: #7a7a73;">Mã đơn hàng:</td>
                <td style="color: #e85d1b; font-weight: 800; font-family: monospace; font-size: 14px;">#{{ $orderCode }}</td>
            </tr>
            <tr>
                <td width="40%" style="color: #7a7a73;">Số tiền hoàn trả:</td>
                <td style="color: #059669; font-weight: 800; font-size: 16px;">{{ $totalAmountFormatted }}</td>
            </tr>
            <tr>
                <td width="40%" style="color: #7a7a73;">Mã GD ngân hàng:</td>
                <td style="color: #2563eb; font-weight: 700; font-family: monospace;">{{ $refCode }}</td>
            </tr>
            <tr>
                <td width="40%" style="color: #7a7a73;">Thời gian xử lý:</td>
                <td style="color: #22221f;">{{ $refundedTime }}</td>
            </tr>
            <tr>
                <td width="40%" style="color: #7a7a73;">Ngân hàng nhận:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $bankName }}</td>
            </tr>
            <tr>
                <td width="40%" style="color: #7a7a73;">Tài khoản nhận:</td>
                <td style="color: #22221f; font-weight: 600; font-family: monospace;">{{ $accountNumber }} ({{ $accountHolder }})</td>
            </tr>
        </table>
    </div>

    <!-- Bank Processing Timing Advice -->
    <div style="background-color: #f8fafc; border-radius: 12px; padding: 16px 18px; margin-top: 20px; border: 1px solid #e2e8f0; font-size: 12px; color: #475569; line-height: 1.6;">
        <div style="font-weight: 700; color: #0f172a; margin-bottom: 6px; font-size: 13px;">⏱️ Thời Gian Nhận Tiền Thực Tế:</div>
        <div style="margin-bottom: 4px;">• Với các ngân hàng hỗ trợ Napas 24/7: Tiền thường vào tài khoản trong vòng <strong>5 - 30 phút</strong>.</div>
        <div>• Với một số ngân hàng ngoài giờ hành chính: Có thể mất từ <strong>1 - 24 giờ làm việc</strong>. Nếu sau 24h bạn vẫn chưa nhận được biến động số dư, xin vui lòng gọi ngay Hotline: <strong style="color: #e85d1b;">1900-8888</strong> để được hỗ trợ kiểm tra trực tiếp.</div>
    </div>
@endsection
