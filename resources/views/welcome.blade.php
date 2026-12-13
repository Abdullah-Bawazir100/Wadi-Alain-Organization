@php
    $org = [
        'name' => (string) config('sharing.organization_name', 'مؤسسة وادي العين للتنمية الاجتماعية'),
        'name_en' => (string) config('sharing.organization_name_en', 'WADI AL AIN SOCIAL DEVELOPMENT ORG. (WASDO)'),
        'logo_url' => asset(ltrim((string) config('sharing.organization_logo_url', '/images/organization-logo.jpg'), '/')),
        'portal_title' => 'نظام إدارة الأرشيف والمشاريع التنموية',
        'portal_title_en' => 'Digital Archive & Development Projects System',
        'colors' => [
            'primary' => (string) config('sharing.brand_colors.primary', '#020066'),
            'secondary' => (string) config('sharing.brand_colors.secondary', '#cd9933'),
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $org['name'] }} — {{ $org['portal_title'] }}</title>
    @include('shared-links.partials.theme-head', ['orgColors' => $org['colors']])
    <style>
        .hero-section {
            max-width: 1220px;
            width: 100%;
            margin: 0 auto;
            padding: 56px 20px 64px;
            flex: 1;
        }
        .hero-grid {
            display: grid;
            grid-template-columns: 1.15fr 0.85fr;
            gap: 32px;
            align-items: center;
        }
        .gold-divider {
            height: 4px;
            width: 56px;
            border-radius: 9999px;
            background: var(--brand-secondary);
            margin-bottom: 18px;
        }
        .hero-title {
            margin: 0 0 16px;
            font-size: clamp(28px, 4vw, 42px);
            font-weight: 800;
            line-height: 1.28;
            color: var(--text-primary);
        }
        .hero-slogan {
            margin: 0 0 12px;
            font-size: 18px;
            font-weight: 700;
            color: var(--brand-primary);
        }
        .hero-desc {
            margin: 0 0 28px;
            font-size: 15px;
            line-height: 1.85;
            color: var(--text-secondary);
            max-width: 580px;
        }
        .pillars-row {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 28px;
        }
        .brand-showcase {
            background: #020066;
            color: #ffffff;
            border-radius: 24px;
            padding: 32px;
            border: 1px solid rgba(205, 153, 51, 0.35);
            box-shadow: var(--shadow-sm);
            display: flex;
            flex-direction: column;
            gap: 22px;
        }
        html.dark .brand-showcase {
            background: #1f1f23;
            border-color: rgba(242, 190, 26, 0.35);
        }
        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 18px;
            margin-top: 44px;
        }
        .feature-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 20px;
            padding: 22px;
            box-shadow: var(--shadow-xs);
        }
        .feature-card h3 {
            margin: 12px 0 8px;
            font-size: 15.5px;
            font-weight: 800;
            color: var(--text-primary);
        }
        .feature-card p {
            margin: 0;
            font-size: 13px;
            line-height: 1.75;
            color: var(--text-tertiary);
        }
        @media (max-width: 900px) {
            .hero-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    @component('shared-links.partials.header', ['org' => $org])
        <span class="wa-pill wa-pill-gold">خادم API فعال</span>
    @endcomponent

    <main class="hero-section">
        <div class="hero-grid">
            <div>
                <div class="gold-divider"></div>
                <h2 class="hero-title">أرشيفك المؤسسي، محفوظ بأمان ومنظَّم بذكاء</h2>
                <p class="hero-slogan">&laquo;نعمل لغدٍ مشرق .. فساهم معنا في البناء&raquo;</p>
                <p class="hero-desc">
                    النظام الرقمي المركزي لإدارة الأرشفة المؤسسية والأقسام والوثائق عبر التخزين السحابي المشفّر (AWS S3) وبوابات المشاركة المؤقتة الآمنة.
                </p>

                <div class="pillars-row">
                    <span class="wa-pill wa-pill-gold">الأصالة &middot; التنمية &middot; الأثر المستدام</span>
                    <span class="wa-pill">صلاحيات هرمية RBAC</span>
                    <span class="wa-pill">Amazon S3 + Pre-Signed URLs</span>
                </div>
            </div>

            <div class="brand-showcase">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                    @include('shared-links.partials.folder-icon', ['sizePx' => 58, 'gradKey' => 'hero', 'hasContents' => true])
                    <span style="padding: 5px 12px; border-radius: 9999px; background: rgba(205, 153, 51, 0.18); border: 1px solid rgba(205, 153, 51, 0.45); color: #f7d358; font-size: 12px; font-weight: 800;">
                        Laravel 12 Backend API
                    </span>
                </div>
                <div>
                    <h3 style="margin: 0 0 8px; font-size: 18px; font-weight: 800; color: #ffffff;">حوكمة وأرشفة رقمية متكاملة</h3>
                    <p style="margin: 0; font-size: 13.5px; line-height: 1.8; color: rgba(255,255,255,0.82);">
                        فصل كامل بين صلاحيات الأقسام، روابط مشاركة مشفرة بصلاحيات عرض وتنزيل مستقلة، وسلة محذوفات ذكية لاستعادة الشجرة الكاملة.
                    </p>
                </div>
                <div style="padding-top: 14px; border-top: 1px solid rgba(255,255,255,0.14); display: flex; justify-content: space-between; font-size: 12px; color: rgba(255,255,255,0.7); font-weight: 700;">
                    <span>بوابة مؤسسية آمنة</span>
                    <span dir="ltr">/api/v1</span>
                </div>
            </div>
        </div>

        <section class="features-grid">
            <div class="feature-card">
                <span class="wa-pill wa-pill-gold">أمان الوثائق</span>
                <h3>تخزين سحابي آمن (S3)</h3>
                <p>رفع وتنزيل مباشر عبر روابط موقعة مؤقتة (Pre-Signed URLs) دون كشف مفاتيح السحابة.</p>
            </div>
            <div class="feature-card">
                <span class="wa-pill wa-pill-gold">حوكمة الوصول</span>
                <h3>صلاحيات دقيقة RBAC</h3>
                <p>أذونات مخصصة للمشرفين والموظفين على مستوى الأقسام والمجلدات العامة مع تدقيق فوري.</p>
            </div>
            <div class="feature-card">
                <span class="wa-pill wa-pill-gold">حماية البيانات</span>
                <h3>سلة محذوفات متكاملة</h3>
                <p>استعادة المجلدات المتداخلة والملفات إلى مسارها الأصلي قبل الحذف النهائي من السحابة.</p>
            </div>
            <div class="feature-card">
                <span class="wa-pill wa-pill-gold">مشاركة آمنة</span>
                <h3>روابط مشاركة مؤقتة</h3>
                <p>بوابة عامة بهوية المؤسسة مع حماية بكلمة مرور ومدة انتهاء مرنة وتحكم كامل بالتنزيل.</p>
            </div>
        </section>
    </main>

    @include('shared-links.partials.footer', ['org' => $org])
</body>
</html>
