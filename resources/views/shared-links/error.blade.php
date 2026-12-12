<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $organization['portal_title'] }} — {{ $organization['name'] }}</title>
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/fonts.css'])
    @else
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@300;400;700;800&display=swap" rel="stylesheet">
    @endif
    <style>
        :root {
            --brand-primary: #050C6B;
            --brand-primary-mid: #102096;
            --brand-secondary: #C89B3C;
            --brand-secondary-dark: #A17820;
            --brand-secondary-soft: #FDF6E3;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Almarai', 'Segoe UI', Tahoma, Arial, sans-serif;
            background:
                radial-gradient(circle at 15% 15%, rgba(200, 155, 60, 0.14), transparent 35%),
                radial-gradient(circle at 85% 20%, rgba(5, 12, 107, 0.08), transparent 35%),
                #F3F6FC;
            color: #0F172A;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .topbar {
            background: linear-gradient(125deg, #03084F 0%, var(--brand-primary) 50%, var(--brand-primary-mid) 100%);
            color: #ffffff;
            border-bottom: 4px solid var(--brand-secondary);
            padding: 18px 24px;
            box-shadow: 0 8px 24px rgba(5, 12, 107, 0.24);
        }
        .topbar-inner {
            max-width: 1120px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .logo-box {
            height: 60px;
            min-width: 72px;
            max-width: 155px;
            padding: 5px 10px;
            border-radius: 14px;
            background: #ffffff;
            border: 2px solid var(--brand-secondary);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.2);
        }
        .logo-box img { max-width: 100%; max-height: 100%; width: auto; height: auto; object-fit: contain; }
        .card {
            max-width: 520px;
            margin: 60px auto;
            background: #ffffff;
            border-radius: 20px;
            border: 1px solid #E2E8F0;
            border-top: 5px solid var(--brand-secondary);
            padding: 38px 30px;
            text-align: center;
            box-shadow: 0 12px 32px rgba(5, 12, 107, 0.12);
        }
        .icon-circle {
            width: 68px;
            height: 68px;
            margin: 0 auto 16px;
            border-radius: 18px;
            background: var(--brand-secondary-soft);
            border: 2px solid var(--brand-secondary);
            color: var(--brand-primary);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .status-badge {
            display: inline-block;
            padding: 5px 14px;
            border-radius: 999px;
            background: var(--brand-secondary-soft);
            color: var(--brand-secondary-dark);
            border: 1px solid rgba(200, 155, 60, 0.35);
            font-weight: 800;
            font-size: 12.5px;
            margin-bottom: 14px;
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <div class="logo-box">
                @if (! empty($organization['logo_url']))
                    <img src="{{ $organization['logo_url'] }}" alt="{{ $organization['name'] }}">
                @else
                    <svg width="32" height="32" viewBox="0 0 36 36" fill="none" aria-hidden="true">
                        <path d="M18 3L5 8.5V17.5C5 25.4 10.5 31.8 18 33.5C25.5 31.8 31 25.4 31 17.5V8.5L18 3Z" fill="#050C6B"/>
                        <path d="M11 14C11 12.9 11.9 12 13 12H16.5L18.2 14H23C24.1 14 25 14.9 25 16V23C25 24.1 24.1 25 23 25H13C11.9 25 11 24.1 11 23V14Z" fill="#C89B3C"/>
                    </svg>
                @endif
            </div>
            <div>
                <h1 style="margin: 0; font-size: 18.5px; font-weight: 800;">{{ $organization['name'] }}</h1>
                <p style="margin: 4px 0 0; font-size: 13px; color: #FDE68A; font-weight: 600;">{{ $organization['portal_title'] }}</p>
            </div>
        </div>
    </header>

    <main style="padding: 0 16px; flex: 1;">
        <div class="card">
            <div class="icon-circle">
                <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
            </div>
            <span class="status-badge">رمز الحالة: {{ $statusCode }}</span>
            <h2 style="margin: 0 0 10px; font-size: 20px; font-weight: 800; color: var(--brand-primary);">تعذر فتح رابط المشاركة</h2>
            <p style="margin: 0; font-size: 14.5px; color: #475569; line-height: 1.75;">{{ $message }}</p>
        </div>
    </main>
</body>
</html>
