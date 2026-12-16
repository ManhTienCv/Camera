@extends('emails.layout')

@section('content')
    <div style="text-align: center; margin-bottom: 24px;">
        <div style="display: inline-block; width: 56px; height: 56px; line-height: 56px; border-radius: 28px; background: {{ $badgeColor }}15; border: 2px solid {{ $badgeColor }}; text-align: center; font-size: 26px; margin-bottom: 10px;">
            ⚠️
        </div>
        <h2 style="font-size: 19px; font-weight: 800; color: #1e293b; margin: 0 0 6px 0;">CẢNH BÁO TỒN KHO SẢN PHẨM</h2>
        <p style="font-size: 13px; color: #64748b; margin: 0;">Thông báo tự động từ phân hệ quản lý kho CameraHub</p>
    </div>

    <p style="font-size: 14px; line-height: 1.6; color: #44443d; margin: 0 0 20px 0;">
        Kính gửi <strong>Bộ phận Quản lý Kho &amp; Bán hàng</strong>,<br>
        @if($isOutOfStock)
            Sản phẩm <strong>{{ $productName }}</strong> vừa chạm mức <strong>0 chiếc</strong> trong kho sau đơn hàng mới nhất. Sản phẩm sẽ tạm thời ngưng nhận đặt hàng cho đến khi được nhập kho bổ sung.
        @else
            Sản phẩm <strong>{{ $productName }}</strong> chỉ còn lại <strong>{{ $remainingStock }} chiếc</strong> trong kho. Vui lòng kiểm tra và lên kế hoạch nhập hàng sớm để tránh gián đoạn kinh doanh.
        @endif
    </p>

    <!-- Product Stock Info Box -->
    <div style="background-color: #faf6ee; border-radius: 14px; padding: 20px; margin-bottom: 24px; border: 1px solid #f2e3cd;">
        <div style="font-size: 12px; font-weight: 700; color: #e85d1b; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 12px;">CHI TIẾT THIẾT BỊ CẦN NHẬP KHO</div>
        <table width="100%" border="0" cellpadding="0" cellspacing="0" style="font-size: 13px; line-height: 1.9;">
            <tr>
                <td width="38%" style="color: #7a7a73;">Tên sản phẩm:</td>
                <td style="color: #22221f; font-weight: 700;">{{ $productName }}</td>
            </tr>
            <tr>
                <td width="38%" style="color: #7a7a73;">Mã SKU:</td>
                <td style="font-family: monospace; font-weight: 700; color: #2563eb;">{{ $sku }}</td>
            </tr>
            <tr>
                <td width="38%" style="color: #7a7a73;">Giá niêm yết:</td>
                <td style="color: #22221f; font-weight: 600;">{{ $priceFormatted }}</td>
            </tr>
            <tr>
                <td width="38%" style="color: #7a7a73;">Số lượng còn lại:</td>
                <td>
                    @if($isOutOfStock)
                        <span style="color: #ef4444; font-weight: 800;">ĐÃ HẾT HÀNG (0 chiếc)</span>
                    @else
                        <span style="color: #f59e0b; font-weight: 800;">SẮP HẾT HÀNG (Còn {{ $remainingStock }} chiếc)</span>
                    @endif
                </td>
            </tr>
            <tr>
                <td width="38%" style="color: #7a7a73;">Thời điểm cảnh báo:</td>
                <td style="color: #22221f;">{{ $alertTime }}</td>
            </tr>
        </table>
    </div>

    <!-- Action Advice -->
    <div style="background-color: #f8fafc; border-radius: 12px; padding: 16px 18px; margin-top: 20px; border: 1px solid #e2e8f0; font-size: 12px; color: #475569; line-height: 1.6;">
        <div style="font-weight: 700; color: #0f172a; margin-bottom: 6px; font-size: 13px;">💡 Khuyến Nghị Hành Động:</div>
        <div style="margin-bottom: 4px;">• Truy cập <strong>Admin Panel &gt; Quản Lý Kho (Inventory Movements)</strong> để kiểm tra lịch sử xuất/nhập.</div>
        <div>• Liên hệ Nhà phân phối / Hãng sản xuất để đặt hàng bổ sung kịp thời.</div>
    </div>
@endsection
