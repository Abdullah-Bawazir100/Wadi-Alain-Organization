<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>بيانات تسجيل الدخول — {{ $organizationName ?? 'مؤسسة وادي العين للتنمية الاجتماعية' }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@400;700;800&display=swap" rel="stylesheet">
</head>
<body style="margin: 0; padding: 24px 12px; background-color: #f3f6fc; font-family: 'Almarai', 'Segoe UI', Tahoma, Arial, sans-serif; direction: rtl; text-align: right; color: #0f172a;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width: 580px; margin: 0 auto; background-color: #ffffff; border-radius: 16px; border: 1px solid #dbe4f3; overflow: hidden; box-shadow: 0 10px 28px rgba(5, 12, 107, 0.08);">
        <tr>
            <td style="padding: 26px 28px; background: linear-gradient(135deg, #050C6B 0%, #102096 100%); color: #ffffff; text-align: center; border-bottom: 4px solid #C89B3C;">
                <h1 style="margin: 0; font-size: 20px; font-weight: bold; color: #ffffff;">{{ $organizationName ?? 'مؤسسة وادي العين للتنمية الاجتماعية' }}</h1>
                <p style="margin: 6px 0 0; font-size: 13px; color: #fde68a; font-weight: 600;">بيانات الدخول إلى النظام المؤسسي</p>
            </td>
        </tr>
        <tr>
            <td style="padding: 28px;">
                <p style="margin: 0 0 14px; font-size: 16px; color: #0f172a;">مرحباً <strong>{{ $recipientName }}</strong>،</p>
                <p style="margin: 0 0 20px; font-size: 14.5px; line-height: 1.8; color: #334155;">
                    تم إنشاء حسابك في نظام <strong>{{ $organizationName ?? 'مؤسسة وادي العين للتنمية الاجتماعية' }}</strong> بنجاح. يمكنك استخدام بيانات الدخول التالية للوصول إلى النظام:
                </p>

                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin: 18px 0 22px; background-color: #f8fafc; border: 1px solid #cbd5e1; border-right: 4px solid #C89B3C; border-radius: 12px;">
                    <tr>
                        <td style="padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 14px;">
                            <span style="color: #64748b; display: inline-block; width: 145px;">اسم المستخدم:</span>
                            <strong dir="ltr" style="color: #050C6B; font-family: 'Courier New', monospace; font-size: 15px;">{{ $userName }}</strong>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 14px 18px; border-bottom: 1px solid #e2e8f0; font-size: 14px;">
                            <span style="color: #64748b; display: inline-block; width: 145px;">البريد الإلكتروني:</span>
                            <strong dir="ltr" style="color: #0f172a; font-size: 14.5px;">{{ $recipientEmail }}</strong>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 14px 18px; font-size: 14px;">
                            <span style="color: #64748b; display: inline-block; width: 145px;">كلمة المرور المؤقتة:</span>
                            <strong dir="ltr" style="display: inline-block; padding: 4px 10px; background-color: #fdf6e3; border: 1px dashed #C89B3C; border-radius: 6px; color: #050C6B; font-family: 'Courier New', monospace; font-size: 16px; letter-spacing: 2px;">{{ $temporaryPassword }}</strong>
                        </td>
                    </tr>
                </table>

                @if ($mustChangePassword ?? true)
                    <div style="margin: 0 0 20px; padding: 12px 16px; background-color: #fef3c7; border: 1px solid #f59e0b; border-radius: 10px; font-size: 13.5px; color: #92400e; line-height: 1.7;">
                        <strong>ملاحظة أمنية:</strong> سيُطلب منك تغيير كلمة المرور المؤقتة فور تسجيل دخولك الأول لحماية حسابك.
                    </div>
                @endif

                @if (! empty($loginUrl))
                    <div style="text-align: center; margin: 24px 0 8px;">
                        <a href="{{ $loginUrl }}" style="display: inline-block; padding: 12px 26px; background-color: #050C6B; color: #ffffff; text-decoration: none; font-weight: bold; font-size: 14.5px; border-radius: 10px; border-bottom: 3px solid #C89B3C;">الدخول إلى النظام</a>
                    </div>
                @endif

                <p style="margin: 18px 0 0; font-size: 12.5px; line-height: 1.7; color: #64748b;">
                    لا تشارك كلمة المرور الخاصة بك مع أي شخص. إذا لم تكن تتوقع هذه الرسالة، يرجى التواصل مع إدارة النظام فوراً.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
