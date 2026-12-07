<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>رمز استعادة كلمة المرور</title>
</head>
<body style="margin: 0; padding: 24px; background-color: #f4f6f9; font-family: Tahoma, Arial, sans-serif; direction: rtl; text-align: right; color: #1f2937;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 560px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; border: 1px solid #e5e7eb; overflow: hidden;">
        <tr>
            <td style="padding: 24px 28px; background-color: #0f172a; color: #ffffff; text-align: center;">
                <h1 style="margin: 0; font-size: 20px; font-weight: bold;">{{ config('app.name', 'مؤسسة وادي العين') }}</h1>
            </td>
        </tr>
        <tr>
            <td style="padding: 28px;">
                <p style="margin: 0 0 16px; font-size: 16px;">مرحباً <strong>{{ $recipientName }}</strong>،</p>
                <p style="margin: 0 0 20px; font-size: 15px; line-height: 1.7; color: #374151;">
                    تلقينا طلباً لاستعادة كلمة المرور الخاصة بحسابك. يرجى استخدام رمز التحقق التالي المكون من 6 أرقام لإتمام العملية:
                </p>

                <div style="margin: 24px 0; padding: 18px; background-color: #f8fafc; border: 2px dashed #0f172a; border-radius: 10px; text-align: center;">
                    <span dir="ltr" style="display: inline-block; font-size: 32px; font-weight: bold; letter-spacing: 10px; color: #0f172a; font-family: 'Courier New', monospace;">{{ $code }}</span>
                </div>

                <p style="margin: 0 0 14px; font-size: 14px; color: #b91c1c; font-weight: bold;">
                    صلاحية هذا الرمز تنتهي خلال {{ $expiresDuration }}.
                </p>

                <p style="margin: 0; font-size: 13px; line-height: 1.7; color: #6b7280;">
                    إذا لم تطلب استعادة كلمة المرور، يمكنك تجاهل هذه الرسالة بأمان ولن يتم إجراء أي تغيير على حسابك. لا تشارك هذا الرمز مع أي شخص.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
