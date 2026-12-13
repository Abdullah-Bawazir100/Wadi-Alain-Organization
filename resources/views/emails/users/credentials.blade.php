<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>بيانات تسجيل الدخول — {{ $organizationName ?? 'مؤسسة وادي العين للتنمية الاجتماعية' }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@400;700;800&display=swap" rel="stylesheet">
</head>
<body style="margin: 0; padding: 28px 12px; background-color: #f8f7f2; font-family: 'Almarai', 'Segoe UI', Tahoma, Arial, sans-serif; direction: rtl; text-align: right; color: #20213a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 580px; margin: 0 auto; background-color: #ffffff; border-radius: 20px; border: 1px solid #e3e0d7; overflow: hidden;">
        <tr>
            <td style="padding: 26px 28px; background: linear-gradient(135deg, #020066 0%, #26267d 100%); color: #ffffff; text-align: center; border-bottom: 4px solid #cd9933;">
                <h1 style="margin: 0; font-size: 20px; font-weight: 800; color: #ffffff;">{{ $organizationName ?? 'مؤسسة وادي العين للتنمية الاجتماعية' }}</h1>
                <p style="margin: 6px 0 0; font-size: 13px; color: #f7d358; font-weight: 700;">بيانات الدخول إلى النظام المؤسسي</p>
            </td>
        </tr>
        <tr>
            <td style="padding: 28px;">
                <p style="margin: 0 0 14px; font-size: 16px; color: #20213a;">مرحباً <strong>{{ $recipientName }}</strong>،</p>
                <p style="margin: 0 0 20px; font-size: 14.5px; line-height: 1.85; color: #4b4d68;">
                    تم إنشاء حسابك في نظام <strong>{{ $organizationName ?? 'مؤسسة وادي العين للتنمية الاجتماعية' }}</strong> بنجاح. يمكنك استخدام بيانات الدخول التالية للوصول إلى النظام:
                </p>

                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin: 18px 0 22px; background-color: #f7f7fa; border: 1px solid #e2e2ea; border-right: 4px solid #cd9933; border-radius: 14px;">
                    <tr>
                        <td style="padding: 14px 18px; border-bottom: 1px solid #e2e2ea; font-size: 14px;">
                            <span style="color: #6e6e86; display: inline-block; width: 145px;">اسم المستخدم:</span>
                            <strong dir="ltr" style="color: #020066; font-family: 'Courier New', monospace; font-size: 15px;">{{ $userName }}</strong>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 14px 18px; border-bottom: 1px solid #e2e2ea; font-size: 14px;">
                            <span style="color: #6e6e86; display: inline-block; width: 145px;">البريد الإلكتروني:</span>
                            <strong dir="ltr" style="color: #20213a; font-size: 14.5px;">{{ $recipientEmail }}</strong>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 14px 18px; font-size: 14px;">
                            <span style="color: #6e6e86; display: inline-block; width: 145px;">كلمة المرور المؤقتة:</span>
                            <strong dir="ltr" style="display: inline-block; padding: 4px 10px; background-color: #fbf7ef; border: 1px dashed #cd9933; border-radius: 8px; color: #020066; font-family: 'Courier New', monospace; font-size: 16px; letter-spacing: 2px;">{{ $temporaryPassword }}</strong>
                        </td>
                    </tr>
                </table>

                @if ($mustChangePassword ?? true)
                    <div style="margin: 0 0 20px; padding: 12px 16px; background-color: #fbf7ef; border: 1px solid #cd9933; border-radius: 12px; font-size: 13.5px; color: #8f6b24; line-height: 1.75;">
                        <strong>ملاحظة أمنية:</strong> سيُطلب منك تغيير كلمة المرور المؤقتة فور تسجيل دخولك الأول لحماية حسابك.
                    </div>
                @endif

                @if (! empty($loginUrl))
                    <div style="text-align: center; margin: 24px 0 8px;">
                        <a href="{{ $loginUrl }}" style="display: inline-block; padding: 12px 28px; background-color: #020066; color: #ffffff; text-decoration: none; font-weight: 700; font-size: 14.5px; border-radius: 12px; border-bottom: 3px solid #cd9933;">الدخول إلى النظام</a>
                    </div>
                @endif

                <p style="margin: 18px 0 0; font-size: 12.5px; line-height: 1.75; color: #6e6e86;">
                    لا تشارك كلمة المرور الخاصة بك مع أي شخص. إذا لم تكن تتوقع هذه الرسالة، يرجى التواصل مع إدارة النظام فوراً.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
