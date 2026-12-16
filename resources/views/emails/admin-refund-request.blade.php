@extends('emails.layout')

@section('content')
    <div style="text-align: center; margin-bottom: 24px;">
        <div style="display: inline-block; width: 56px; height: 56px; line-height: 56px; border-radius: 28px; background: #fef2f2; border: 2px solid #fecaca; text-align: center; font-size: 26px; margin-bottom: 10px;">
            💸
        </div>
        <h2 style="font-size: 19px; font-weight: 800; color: #991b1b; margin: 0 0 6px 0;">YÊU CẦU HOÀN TIỀN TỪ KHÁCH HÀNG</h2>
        <p style="font-size: 13px; color: #b91c1c; margin: 0;">Đơn hàng trực tuyến đã thanh toán được yêu cầu hủy &amp; hoàn tiền</p>
    </div>

    <p style="font-size: 14px; line-height: 1.6; color: #44443d; margin: 0 0 20px 0;">
        Kính gửi <strong>Bộ phận Kế toán &amp; Ban Quản trị</strong>,<br>
        Khách hàng <strong>{{ $customerName }}</strong> vừa thực hiện yêu cầu hủy đơn hàng đã thanh toán <strong>#{{ $orderCode }}</strong> và đề nghị hoàn tiền về tài khoản ngân hàng.
    </p>

    <!-- Refund Request Box -->
    <div style="background-color: #faf6ee; border-radius: 14px; padding: 20px; margin-bottom: 24px; border: 1px solid #f2e3cd;">
        <div style="font-size: 12px; font-weight: 700; color: #dc2626; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 12px;">THÔNG TIN YÊU CẦU HOÀN TIỀN</div>
        <table width="100%" border="0" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.9;">
            <tr>
                <td width="38%" style="color: #7a7a73;">Mã đơn hàng:</td>
                <td style="color: #dc2626; font-weight: 800; font-family: monospace; font-size: 14px;">#{{ $orderCode }}</td>
            </tr>
            <tr>
                <td width="38%" style="color: #7a7a73;">Số tiền cần hoàn:</td>
                <td style="color: #dc2626; font-weight: 800; font-size: 16px;">{{ $totalAmountFormatted }}</td>
            </tr>
            <tr>
                <td width="38%" style="color: #7a7a73;">Khách hàng:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $customerName }} ({{ $customerPhone }})</td>
            </tr>
            <tr>
                <td width="38%" style="color: #7a7a73;">Email khách:</td>
                <td style="color: #2563eb;">{{ $customerEmail }}</td>
            </tr>
            <tr>
                <td width="38%" style="color: #7a7a73;">Lý do hủy đơn:</td>
                <td style="color: #b91c1c; font-style: italic;">{{ $cancelReason }}</td>
            </tr>
            <tr>
                <td width="38%" style="color: #7a7a73;">Thời gian yêu cầu:</td>
                <td style="color: #22221f;">{{ $requestTime }}</td>
            </tr>
        </table>
    </div>

    <!-- Customer Bank Details Box -->
    <div style="background-color: #f0fdf4; border-radius: 14px; padding: 20px; margin-bottom: 24px; border: 1px solid #bbf7d0;">
        <div style="font-size: 12px; font-weight: 700; color: #166534; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 12px;">STK NGÂN HÀNG NHẬN HOÀN TIỀN CỦA KHÁCH</div>
        <table width="100%" border="0" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.9;">
            <tr>
                <td width="38%" style="color: #166534;">Ngân hàng thụ hưởng:</td>
                <td style="color: #0f172a; font-weight: 700;">{{ $bankName }}</td>
            </tr>
            <tr>
                <td width="38%" style="color: #166534;">Số tài khoản:</td>
                <td style="color: #15803d; font-weight: 800; font-family: monospace; font-size: 15px;">{{ $accountNumber }}</td>
            </tr>
            <tr>
                <td width="38%" style="color: #166534;">Tên chủ tài khoản:</td>
                <td style="color: #0f172a; font-weight: 700; text-transform: uppercase;">{{ $accountHolder }}</td>
            </tr>
        </table>
    </div>

    <!-- Accountant Instructions -->
    <div style="background-color: #f8fafc; border-radius: 12px; padding: 16px 18px; margin-top: 20px; border: 1px solid #e2e8f0; font-size: 12px; color: #475569; line-height: 1.6;">
        <div style="font-weight: 700; color: #0f172a; margin-bottom: 6px; font-size: 13px;">📌 Quy Trình Xử Lý Hoàn Tiền:</div>
        <div style="margin-bottom: 4px;">1. Kế toán đối soát sao kê tài khoản ngân hàng để xác nhận đơn đã nhận tiền thực tế.</div>
        <div style="margin-bottom: 4px;">2. Thực hiện chuyển khoản số tiền <strong>{{ $totalAmountFormatted }}</strong> vào STK nêu trên.</div>
        <div>3. Truy cập <strong>Admin Panel &gt; Chi tiết đơn #{{ $orderCode }}</strong> &gt; Nhập <strong>Mã giao dịch ngân hàng</strong> và bấm <strong>Xác nhận hoàn tiền</strong> để hệ thống tự động gửi email xác nhận cho khách.</div>
    </div>
@endsection
