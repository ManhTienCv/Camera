<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #fdfbf7; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; color: #22221f;">
    <table border="0" cellpadding="0" cellspacing="0" width="100%" style="table-layout: fixed; background-color: #fdfbf7; padding: 30px 0;">
        <tr>
            <td align="center">
                <!-- Main Container (600px) -->
                <table border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; background-color: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 20px rgba(0, 0, 0, 0.06); border: 1px solid #f5ede0;">
                    <!-- Brand Header Banner -->
                    <tr>
                        <td style="background: linear-gradient(135deg, #151513 0%, #22221f 100%); padding: 32px 40px; text-align: center;">
                            <div style="display: inline-block; padding: 6px 14px; background: rgba(255,255,255,0.1); border-radius: 20px; border: 1px solid rgba(255,255,255,0.2); margin-bottom: 8px;">
                                <span style="color: {{ $badgeColor ?? '#f17a35' }}; font-weight: 800; font-size: 13px; letter-spacing: 1px;">{{ $badgeText ?? '📷 CAMERAHUB VIETNAM' }}</span>
                            </div>
                            <h1 style="margin: 0; color: #ffffff; font-size: 22px; font-weight: 700; letter-spacing: -0.5px;">{{ $title }}</h1>
                        </td>
                    </tr>

                    <!-- Body Content -->
                    <tr>
                        <td style="padding: 36px 40px; background-color: #ffffff;">
                            @yield('content')
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color: #faf6ee; padding: 24px 40px; text-align: center; border-top: 1px solid #f5ede0;">
                            <p style="margin: 0 0 6px 0; font-size: 13px; font-weight: 600; color: #44443d;">CameraHub - Cửa hàng Máy ảnh &amp; Phụ kiện Nhiếp ảnh Chuyên nghiệp</p>
                            <p style="margin: 0; font-size: 11px; color: #7a7a73; line-height: 1.5;">
                                Hotline: 1900-8888 • Email hỗ trợ: nvmtein@gmail.com<br>
                                Địa chỉ: Showroom CameraHub, Số 10 Cầu Giấy, Hà Nội
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
