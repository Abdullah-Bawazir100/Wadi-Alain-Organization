<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>رمز استعادة كلمة المرور — {{ $organizationName ?? config('sharing.organization_name', 'مؤسسة وادي العين للتنمية الاجتماعية') }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@400;700;800&display=swap" rel="stylesheet">
</head>
<body style="margin: 0; padding: 28px 12px; background-color: #f8f7f2; font-family: 'Almarai', 'Segoe UI', Tahoma, Arial, sans-serif; direction: rtl; text-align: right; color: #20213a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 560px; margin: 0 auto; background-color: #ffffff; border-radius: 20px; border: 1px solid #e3e0d7; overflow: hidden;">
        <tr>
            <td style="padding: 26px 28px; background: linear-gradient(135deg, #020066 0%, #26267d 100%); color: #ffffff; text-align: center; border-bottom: 4px solid #cd9933;">
                <h1 style="margin: 0; font-size: 20px; font-weight: 800; color: #ffffff;">{{ $organizationName ?? config('sharing.organization_name', 'مؤسسة وادي العين للتنمية الاجتماعية') }}</h1>
                <p style="margin: 6px 0 0; font-size: 13px; color: #f7d358; font-weight: 700;">استعادة كلمة المرور</p>
            </td>
        </tr>
        <tr>
            <td style="padding: 28px;">
                <p style="margin: 0 0 16px; font-size: 16px; color: #20213a;">مرحباً <strong>{{ $recipientName }}</strong>،</p>
                <p style="margin: 0 0 20px; font-size: 14.5px; line-height: 1.85; color: #4b4d68;">
                    تلقينا طلباً لاستعادة كلمة المرور الخاصة بحسابك. يرجى استخدام رمز التحقق التالي المكون من 6 أرقام لإتمام العملية:
                </p>

                <div style="margin: 24px 0; padding: 18px; background-color: #fbf7ef; border: 2px dashed #cd9933; border-radius: 14px; text-align: center;">
                    <span dir="ltr" style="display: inline-block; font-size: 32px; font-weight: 800; letter-spacing: 10px; color: #020066; font-family: 'Courier New', monospace;">{{ $code }}</span>
                </div>

                <p style="margin: 0 0 14px; font-size: 14px; color: #8c2a22; font-weight: 700;">
                    صلاحية هذا الرمز تنتهي خلال {{ $expiresDuration }}.
                </p>

                <p style="margin: 0; font-size: 13px; line-height: 1.75; color: #6e6e86;">
                    إذا لم تطلب استعادة كلمة المرور، يمكنك تجاهل هذه الرسالة بأمان ولن يتم إجراء أي تغيير على حسابك. لا تشارك هذا الرمز مع أي شخص.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
