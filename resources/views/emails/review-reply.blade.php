@extends('emails.layout')

@section('content')
    <div style="text-align: center; margin-bottom: 24px;">
        <div style="display: inline-block; width: 56px; height: 56px; line-height: 56px; border-radius: 28px; background: #fff7ed; border: 2px solid #fed7aa; text-align: center; font-size: 26px; margin-bottom: 10px;">
            💬
        </div>
        <h2 style="font-size: 19px; font-weight: 800; color: #9a3412; margin: 0 0 6px 0;">PHẢN HỒI ĐÁNH GIÁ SẢN PHẨM</h2>
        <p style="font-size: 13px; color: #c2410c; margin: 0;">Đội ngũ hỗ trợ CameraHub vừa phản hồi đánh giá của bạn</p>
    </div>

    <p style="font-size: 14px; line-height: 1.6; color: #44443d; margin: 0 0 20px 0;">
        Xin chào <strong>{{ $customerName }}</strong>,<br>
        Cảm ơn bạn đã dành thời gian đánh giá trải nghiệm sản phẩm <strong>{{ $productName }}</strong> tại CameraHub. Ban Quản trị &amp; Đội ngũ Chăm sóc khách hàng vừa gửi phản hồi chính thức cho nhận xét của bạn:
    </p>

    <!-- Customer Review Snippet -->
    <div style="background-color: #faf6ee; border-radius: 12px; padding: 16px 18px; margin-bottom: 20px; border: 1px solid #f2e3cd;">
        <div style="font-size: 11px; font-weight: 700; color: #7a7a73; text-transform: uppercase; margin-bottom: 6px;">ĐÁNH GIÁ CỦA BẠN:</div>
        <div style="margin-bottom: 6px; font-size: 14px;">{{ $ratingDisplay }}</div>
        <div style="font-size: 13px; color: #44443d; font-style: italic; line-height: 1.5;">“{{ $customerComment }}”</div>
    </div>

    <!-- Admin Official Reply Box -->
    <div style="background-color: #eff6ff; border-left: 4px solid #3b82f6; border-radius: 8px; padding: 18px 20px; margin-bottom: 24px;">
        <div style="font-size: 12px; font-weight: 700; color: #1e40af; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">
            📷 PHẢN HỒI TỪ ĐỘI NGŨ CAMERAHUB ({{ $replyTime }}):
        </div>
        <div style="font-size: 14px; color: #1e293b; line-height: 1.7; font-weight: 500;">
            {!! nl2br(e($replyContent)) !!}
        </div>
    </div>

    <p style="font-size: 13px; color: #7a7a73; line-height: 1.6; margin: 20px 0 0 0; text-align: center;">
        Sự đóng góp của bạn giúp cộng đồng nhiếp ảnh có thêm góc nhìn khách quan và giúp CameraHub ngày càng hoàn thiện dịch vụ!
    </p>
@endsection
