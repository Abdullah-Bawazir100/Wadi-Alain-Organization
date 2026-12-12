<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>رمز استعادة كلمة المرور — {{ $organizationName ?? config('sharing.organization_name', 'مؤسسة وادي العين للتنمية الاجتماعية') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@400;700;800&display=swap" rel="stylesheet">
</head>
<body style="margin: 0; padding: 24px 12px; background-color: #f3f6fc; font-family: 'Almarai', 'Segoe UI', Tahoma, Arial, sans-serif; direction: rtl; text-align: right; color: #0f172a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 560px; margin: 0 auto; background-color: #ffffff; border-radius: 16px; border: 1px solid #dbe4f3; overflow: hidden; box-shadow: 0 10px 28px rgba(5, 12, 107, 0.08);">
        <tr>
            <td style="padding: 26px 28px; background: linear-gradient(135deg, #050C6B 0%, #102096 100%); color: #ffffff; text-align: center; border-bottom: 4px solid #C89B3C;">
                <h1 style="margin: 0; font-size: 20px; font-weight: bold; color: #ffffff;">{{ $organizationName ?? config('sharing.organization_name', 'مؤسسة وادي العين للتنمية الاجتماعية') }}</h1>
                <p style="margin: 6px 0 0; font-size: 13px; color: #fde68a; font-weight: 600;">استعادة كلمة المرور</p>
            </td>
        </tr>
        <tr>
            <td style="padding: 28px;">
                <p style="margin: 0 0 16px; font-size: 16px; color: #0f172a;">مرحباً <strong>{{ $recipientName }}</strong>،</p>
                <p style="margin: 0 0 20px; font-size: 14.5px; line-height: 1.8; color: #334155;">
                    تلقينا طلباً لاستعادة كلمة المرور الخاصة بحسابك. يرجى استخدام رمز التحقق التالي المكون من 6 أرقام لإتمام العملية:
                </p>

                <div style="margin: 24px 0; padding: 18px; background-color: #fdf6e3; border: 2px dashed #C89B3C; border-radius: 12px; text-align: center;">
                    <span dir="ltr" style="display: inline-block; font-size: 32px; font-weight: bold; letter-spacing: 10px; color: #050C6B; font-family: 'Courier New', monospace;">{{ $code }}</span>
                </div>

                <p style="margin: 0 0 14px; font-size: 14px; color: #b91c1c; font-weight: bold;">
                    صلاحية هذا الرمز تنتهي خلال {{ $expiresDuration }}.
                </p>

                <p style="margin: 0; font-size: 13px; line-height: 1.7; color: #64748b;">
                    إذا لم تطلب استعادة كلمة المرور، يمكنك تجاهل هذه الرسالة بأمان ولن يتم إجراء أي تغيير على حسابك. لا تشارك هذا الرمز مع أي شخص.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
