<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $organization['portal_title'] }} — {{ $organization['name'] }}</title>
    @include('shared-links.partials.theme-head', ['orgColors' => $organization['colors'] ?? []])
    <style>
        .error-main {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 36px 20px;
        }
        .error-card {
            max-width: 480px;
            width: 100%;
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 24px;
            padding: 40px 30px;
            text-align: center;
            box-shadow: var(--shadow-sm);
        }
        .error-circle {
            width: 80px;
            height: 80px;
            border-radius: 9999px;
            margin: 0 auto 20px;
            background: var(--feedback-error-bg);
            border: 1px solid var(--feedback-error-border);
            color: var(--feedback-error-fg);
            display: flex;
            align-items: center;
            justify-content: center;
        }
    </style>
</head>
<body>
    @component('shared-links.partials.header', ['org' => $organization])
        <span class="wa-pill wa-pill-error">حالة: {{ $statusCode }}</span>
    @endcomponent

    <main class="error-main">
        <div class="error-card">
            <div class="error-circle">
                <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
            </div>
            <span class="wa-pill wa-pill-gold" style="margin-bottom: 14px;">رمز الحالة: {{ $statusCode }}</span>
            <h2 style="margin: 0 0 10px; font-size: 22px; font-weight: 800; color: var(--text-primary);">تعذر فتح رابط المشاركة</h2>
            <p style="margin: 0; font-size: 14.5px; color: var(--text-secondary); line-height: 1.8;">{{ $message }}</p>
        </div>
    </main>

    @include('shared-links.partials.footer', ['org' => $organization])
</body>
</html>
