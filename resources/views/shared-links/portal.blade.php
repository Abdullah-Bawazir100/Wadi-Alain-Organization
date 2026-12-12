<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $data['organization']['portal_title'] }} — {{ $data['organization']['name'] }}</title>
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
            --brand-primary-bright: #1D35C4;
            --brand-primary-light: #EEF2FF;
            --brand-secondary: #C89B3C;
            --brand-secondary-bright: #DDB14D;
            --brand-secondary-dark: #A17820;
            --brand-secondary-soft: #FEF8E7;
            --surface-bg: #F3F6FC;
            --surface-card: #FFFFFF;
            --text-main: #0F172A;
            --text-muted: #52627A;
            --border-color: #E2E8F0;
            --shadow-soft: 0 10px 30px -10px rgba(5, 12, 107, 0.14);
            --shadow-hover: 0 16px 36px -12px rgba(5, 12, 107, 0.22);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: 'Almarai', 'Segoe UI', Tahoma, Arial, sans-serif;
            background:
                radial-gradient(circle at 12% 8%, rgba(200, 155, 60, 0.12) 0%, transparent 32%),
                radial-gradient(circle at 88% 18%, rgba(5, 12, 107, 0.08) 0%, transparent 36%),
                var(--surface-bg);
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .topbar {
            position: relative;
            background: linear-gradient(125deg, #03084F 0%, var(--brand-primary) 45%, var(--brand-primary-mid) 100%);
            color: #ffffff;
            border-bottom: 4px solid var(--brand-secondary);
            padding: 18px 24px;
            box-shadow: 0 8px 28px rgba(5, 12, 107, 0.28);
            overflow: hidden;
        }
        .topbar::before {
            content: '';
            position: absolute;
            inset: 0;
            background: radial-gradient(circle at 15% 50%, rgba(200, 155, 60, 0.18), transparent 45%);
            pointer-events: none;
        }
        .topbar-inner {
            position: relative;
            z-index: 1;
            max-width: 1160px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .logo-box {
            height: 64px;
            min-width: 78px;
            max-width: 170px;
            padding: 6px 12px;
            border-radius: 14px;
            background: #ffffff;
            border: 2px solid var(--brand-secondary);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
            flex-shrink: 0;
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.22);
        }
        .logo-box img {
            max-height: 100%;
            max-width: 100%;
            width: auto;
            height: auto;
            object-fit: contain;
        }
        .brand-text h1 {
            margin: 0;
            font-size: 19px;
            font-weight: 800;
            letter-spacing: 0.2px;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.25);
        }
        .brand-text p {
            margin: 4px 0 0;
            font-size: 13px;
            color: #FDE68A;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .badges {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .badge {
            padding: 7px 14px;
            border-radius: 999px;
            font-size: 12.5px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            backdrop-filter: blur(8px);
        }
        .badge-gold {
            background: linear-gradient(135deg, var(--brand-secondary) 0%, var(--brand-secondary-bright) 100%);
            color: #ffffff;
            box-shadow: 0 3px 12px rgba(200, 155, 60, 0.35);
        }
        .badge-blue {
            background: rgba(255, 255, 255, 0.14);
            color: #ffffff;
            border: 1px solid rgba(255, 255, 255, 0.26);
        }
        .container {
            width: 100%;
            max-width: 1160px;
            margin: 28px auto 34px;
            padding: 0 18px;
            flex: 1;
            animation: fadeUp 0.35s ease-out;
        }
        .card {
            background: var(--surface-card);
            border: 1px solid rgba(226, 232, 240, 0.9);
            border-radius: 20px;
            box-shadow: var(--shadow-soft);
            overflow: hidden;
        }
        .card-header {
            padding: 22px 26px;
            border-bottom: 1px solid var(--border-color);
            background: linear-gradient(120deg, #ffffff 45%, var(--brand-primary-light) 100%);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
        }
        .header-title-row {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 8px;
        }
        .header-title-icon {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--brand-primary) 0%, var(--brand-primary-mid) 100%);
            color: var(--brand-secondary-bright);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(5, 12, 107, 0.2);
            flex-shrink: 0;
        }
        .breadcrumbs {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
            font-size: 13px;
            padding: 6px 12px;
            background: #ffffff;
            border: 1px solid var(--border-color);
            border-radius: 999px;
            color: var(--text-muted);
        }
        .breadcrumbs a {
            color: var(--brand-primary-mid);
            text-decoration: none;
            font-weight: 700;
            transition: color 0.15s ease;
        }
        .breadcrumbs a:hover {
            color: var(--brand-secondary-dark);
        }
        .breadcrumbs .sep {
            color: var(--brand-secondary);
            font-weight: 800;
        }
        .breadcrumbs .current {
            color: var(--brand-primary);
            font-weight: 800;
        }
        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .search-form {
            display: flex;
            gap: 8px;
            align-items: center;
            background: #ffffff;
            padding: 4px;
            border: 1px solid #CBD5E1;
            border-radius: 12px;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
        }
        .search-form:focus-within {
            border-color: var(--brand-primary-mid);
            box-shadow: 0 0 0 3px rgba(5, 12, 107, 0.12);
        }
        .input-clean {
            border: none;
            outline: none;
            padding: 7px 10px;
            font-size: 14px;
            font-family: inherit;
            background: transparent;
            min-width: 210px;
            color: var(--text-main);
        }
        .input {
            padding: 11px 14px;
            border-radius: 12px;
            border: 1.5px solid #CBD5E1;
            font-size: 14px;
            font-family: inherit;
            outline: none;
            width: 100%;
            transition: all 0.18s ease;
        }
        .input:focus {
            border-color: var(--brand-primary);
            box-shadow: 0 0 0 4px rgba(5, 12, 107, 0.12);
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            padding: 9px 16px;
            border-radius: 11px;
            font-size: 13.5px;
            font-weight: 700;
            font-family: inherit;
            cursor: pointer;
            text-decoration: none;
            border: none;
            transition: transform 0.16s ease, box-shadow 0.16s ease, background 0.16s ease;
            white-space: nowrap;
        }
        .btn:hover {
            transform: translateY(-1px);
        }
        .btn-primary {
            background: linear-gradient(135deg, var(--brand-primary) 0%, var(--brand-primary-mid) 100%);
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(5, 12, 107, 0.22);
        }
        .btn-primary:hover {
            background: linear-gradient(135deg, var(--brand-primary-mid) 0%, var(--brand-primary-bright) 100%);
            box-shadow: 0 6px 16px rgba(5, 12, 107, 0.3);
        }
        .btn-gold {
            background: linear-gradient(135deg, var(--brand-secondary) 0%, var(--brand-secondary-bright) 100%);
            color: #ffffff;
            box-shadow: 0 4px 12px rgba(200, 155, 60, 0.28);
        }
        .btn-gold:hover {
            background: linear-gradient(135deg, var(--brand-secondary-dark) 0%, var(--brand-secondary) 100%);
            box-shadow: 0 6px 16px rgba(200, 155, 60, 0.38);
        }
        .btn-outline {
            background: #ffffff;
            color: var(--brand-primary);
            border: 1px solid #CBD5E1;
        }
        .btn-outline:hover {
            background: var(--brand-primary-light);
            border-color: var(--brand-primary-mid);
        }
        .view-toggle {
            display: inline-flex;
            background: #F1F5F9;
            padding: 4px;
            border-radius: 11px;
            border: 1px solid var(--border-color);
            gap: 4px;
        }
        .toggle-btn {
            border: none;
            background: transparent;
            color: var(--text-muted);
            padding: 6px 10px;
            border-radius: 8px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 12.5px;
            font-weight: 700;
            font-family: inherit;
            transition: all 0.15s ease;
        }
        .toggle-btn.active {
            background: #ffffff;
            color: var(--brand-primary);
            box-shadow: 0 2px 6px rgba(5, 12, 107, 0.12);
        }
        .section {
            padding: 22px 26px;
        }
        .section-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
            gap: 12px;
        }
        .section-title {
            margin: 0;
            font-size: 15.5px;
            font-weight: 800;
            color: var(--brand-primary);
            display: flex;
            align-items: center;
            gap: 9px;
        }
        .count-pill {
            padding: 2px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 800;
            background: var(--brand-secondary-soft);
            color: var(--brand-secondary-dark);
            border: 1px solid rgba(200, 155, 60, 0.35);
        }
        .folders-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(245px, 1fr));
            gap: 14px;
        }
        .folder-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 15px 16px;
            border: 1px solid var(--border-color);
            border-radius: 14px;
            background: linear-gradient(145deg, #ffffff 0%, #FAFBFD 100%);
            text-decoration: none;
            color: inherit;
            transition: all 0.2s ease;
        }
        .folder-card:hover {
            border-color: var(--brand-secondary);
            background: linear-gradient(145deg, #ffffff 0%, var(--brand-secondary-soft) 100%);
            transform: translateY(-2px);
            box-shadow: var(--shadow-hover);
        }
        .folder-left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }
        .folder-icon {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--brand-secondary-soft) 0%, #FDE8B0 100%);
            border: 1px solid rgba(200, 155, 60, 0.4);
            color: var(--brand-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .folder-meta {
            min-width: 0;
        }
        .folder-meta strong {
            display: block;
            font-size: 14.5px;
            font-weight: 700;
            color: var(--brand-primary);
            margin-bottom: 3px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .folder-meta span {
            font-size: 12px;
            color: var(--text-muted);
        }
        .folder-arrow {
            color: var(--brand-secondary-dark);
            opacity: 0.55;
            transition: transform 0.2s ease, opacity 0.2s ease;
            flex-shrink: 0;
        }
        .folder-card:hover .folder-arrow {
            opacity: 1;
            transform: translateX(-4px);
        }
        .files-table-wrap {
            border: 1px solid var(--border-color);
            border-radius: 14px;
            overflow: hidden;
        }
        .files-table {
            width: 100%;
            border-collapse: collapse;
        }
        .files-table th {
            text-align: right;
            font-size: 12.5px;
            font-weight: 800;
            color: var(--brand-primary);
            padding: 13px 14px;
            border-bottom: 2px solid var(--border-color);
            background: #F8FAFC;
        }
        .files-table td {
            padding: 14px;
            border-bottom: 1px solid #F1F5F9;
            font-size: 14px;
            vertical-align: middle;
        }
        .files-table tbody tr {
            transition: background 0.15s ease;
        }
        .files-table tbody tr:hover {
            background: #F8FAFF;
        }
        .files-table tbody tr:last-child td {
            border-bottom: none;
        }
        .files-cards-grid {
            display: none;
            grid-template-columns: repeat(auto-fill, minmax(265px, 1fr));
            gap: 14px;
        }
        .file-grid-card {
            border: 1px solid var(--border-color);
            border-radius: 14px;
            padding: 16px;
            background: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 14px;
            transition: all 0.2s ease;
        }
        .file-grid-card:hover {
            border-color: var(--brand-primary-mid);
            box-shadow: var(--shadow-hover);
            transform: translateY(-2px);
        }
        .file-name-cell {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }
        .file-badge {
            width: 42px;
            height: 42px;
            border-radius: 11px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .ext-chip {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 7px;
            font-size: 11.5px;
            font-weight: 800;
            letter-spacing: 0.4px;
            background: #F1F5F9;
            color: var(--brand-primary);
        }
        .cat-pdf { background: #FEE2E2; color: #B91C1C; }
        .cat-image { background: #DCFCE7; color: #15803D; }
        .cat-video { background: #F3E8FF; color: #7E22CE; }
        .cat-spreadsheet { background: #CCFBF1; color: #0F766E; }
        .cat-document { background: #DBEAFE; color: #1D4ED8; }
        .cat-archive { background: var(--brand-secondary-soft); color: var(--brand-secondary-dark); }
        .cat-audio { background: #FFE4E6; color: #BE123C; }
        .cat-presentation { background: #FFEDD5; color: #C2410C; }
        .cat-file { background: #E2E8F0; color: #334155; }
        .single-spotlight {
            padding: 34px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
            flex-wrap: wrap;
            background: radial-gradient(circle at 90% 15%, var(--brand-secondary-soft), transparent 45%);
        }
        .password-box {
            max-width: 460px;
            margin: 52px auto;
            padding: 36px 28px;
            text-align: center;
            border-top: 5px solid var(--brand-secondary);
        }
        .lock-circle {
            width: 72px;
            height: 72px;
            margin: 0 auto 18px;
            border-radius: 20px;
            background: linear-gradient(135deg, var(--brand-secondary-soft) 0%, #FDE8B0 100%);
            border: 2px solid var(--brand-secondary);
            color: var(--brand-primary);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 20px rgba(200, 155, 60, 0.25);
        }
        .error-text {
            color: #DC2626;
            font-size: 13px;
            font-weight: 700;
            margin-top: 4px;
        }
        .empty-state {
            text-align: center;
            padding: 44px 16px;
            color: var(--text-muted);
            font-size: 14.5px;
            background: #FAFBFD;
            border: 1px dashed #CBD5E1;
            border-radius: 14px;
        }
        .pagination-wrap {
            display: flex;
            justify-content: center;
            gap: 8px;
            padding: 20px 0 4px;
            flex-wrap: wrap;
        }
        .page-link {
            padding: 8px 14px;
            border-radius: 10px;
            border: 1px solid var(--border-color);
            text-decoration: none;
            color: var(--brand-primary);
            font-weight: 700;
            font-size: 13px;
            background: #ffffff;
            transition: all 0.15s ease;
        }
        .page-link:hover {
            border-color: var(--brand-secondary);
            background: var(--brand-secondary-soft);
        }
        .page-link.active {
            background: var(--brand-primary);
            color: #ffffff;
            border-color: var(--brand-primary);
            box-shadow: 0 4px 10px rgba(5, 12, 107, 0.22);
        }
        .footer {
            text-align: center;
            padding: 18px 16px 24px;
            font-size: 12.5px;
            color: var(--text-muted);
        }
        @media (max-width: 780px) {
            .files-table-wrap { border: none; }
            .files-table thead { display: none; }
            .files-table, .files-table tbody, .files-table tr, .files-table td { display: block; width: 100%; }
            .files-table tr {
                border: 1px solid var(--border-color);
                border-radius: 14px;
                padding: 12px 14px;
                margin-bottom: 12px;
                background: #ffffff;
            }
            .files-table td { border: none; padding: 6px 0; }
            .input-clean { min-width: 150px; }
        }
    </style>
</head>
<body>
    @php
        $org = $data['organization'];
        $link = $data['shared_link'];
        $allowDownload = $data['allow_download'];
        $unlocked = $data['unlocked'];
        $breadcrumbs = $data['breadcrumbs'] ?? [];
        $children = $data['children'] ?? collect();
        $files = $data['files'] ?? null;
        $singleFile = $data['single_file'] ?? null;

        $renderCategoryIcon = static function (string $category): string {
            return match ($category) {
                'pdf' => '<svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M9 15v-2h1.5a1 1 0 1 1 0 2H9z"/></svg>',
                'image' => '<svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
                'video' => '<svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="15" height="14" rx="2"/><polygon points="23 7 17 12 23 17 23 7"/></svg>',
                'audio' => '<svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>',
                'spreadsheet' => '<svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="3" y1="15" x2="21" y2="15"/><line x1="9" y1="3" x2="9" y2="21"/></svg>',
                'archive' => '<svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/></svg>',
                default => '<svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
            };
        };
    @endphp

    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand">
                <div class="logo-box">
                    @if (! empty($org['logo_url']))
                        <img src="{{ $org['logo_url'] }}" alt="{{ $org['name'] }}">
                    @else
                        <svg width="36" height="36" viewBox="0 0 36 36" fill="none" aria-hidden="true">
                            <path d="M18 3L5 8.5V17.5C5 25.4 10.5 31.8 18 33.5C25.5 31.8 31 25.4 31 17.5V8.5L18 3Z" fill="#050C6B"/>
                            <path d="M11 14C11 12.9 11.9 12 13 12H16.5L18.2 14H23C24.1 14 25 14.9 25 16V23C25 24.1 24.1 25 23 25H13C11.9 25 11 24.1 11 23V14Z" fill="#C89B3C"/>
                        </svg>
                    @endif
                </div>
                <div class="brand-text">
                    <h1>{{ $org['name'] }}</h1>
                    <p>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                        </svg>
                        {{ $org['portal_title'] }}
                    </p>
                </div>
            </div>

            <div class="badges">
                @if ($link->expires_at)
                    <span class="badge badge-blue">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
                        </svg>
                        صالح حتى: <span dir="ltr">{{ $link->expires_at->format('Y-m-d H:i') }}</span>
                    </span>
                @endif
                @if ($allowDownload)
                    <span class="badge badge-gold">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                        العرض والتنزيل مسموح
                    </span>
                @else
                    <span class="badge badge-blue">للعرض فقط</span>
                @endif
            </div>
        </div>
    </header>

    <main class="container">
        @if (! $unlocked)
            <div class="card password-box">
                <div class="lock-circle">
                    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <rect x="3" y="11" width="18" height="11" rx="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                </div>
                <h2 style="margin: 0 0 8px; font-size: 20px; font-weight: 800; color: var(--brand-primary);">هذا الرابط محمي بكلمة مرور</h2>
                <p style="margin: 0 0 22px; font-size: 14px; color: var(--text-muted); line-height: 1.7;">
                    أدخل كلمة المرور المقدمة من المرسل لعرض واستعراض الملفات والمجلدات المشاركة.
                </p>

                <form method="POST" action="{{ route('public.share.web.verify-password', ['token' => $token]) }}">
                    @csrf
                    <div style="display: flex; flex-direction: column; gap: 12px;">
                        <input type="password" name="password" class="input" placeholder="أدخل كلمة المرور..." required autofocus>
                        @error('password')
                            <div class="error-text">{{ $message }}</div>
                        @enderror
                        <button type="submit" class="btn btn-primary" style="padding: 12px 18px; font-size: 14.5px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/>
                            </svg>
                            تحقق وفتح المشاركة
                        </button>
                    </div>
                </form>
            </div>
        @else
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="header-title-row">
                            <span class="header-title-icon">
                                @if ($singleFile !== null)
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                @else
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M10 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2h-8l-2-2z"/></svg>
                                @endif
                            </span>
                            <h2 style="margin: 0; font-size: 19px; font-weight: 800; color: var(--brand-primary);">
                                {{ $link->title ?: ($data['folder']->name ?? $singleFile?->original_name ?? 'محتويات المشاركة') }}
                            </h2>
                        </div>

                        <nav class="breadcrumbs" aria-label="Breadcrumb">
                            @foreach ($breadcrumbs as $index => $crumb)
                                @if ($index > 0)
                                    <span class="sep">/</span>
                                @endif
                                @if ($index === count($breadcrumbs) - 1)
                                    <span class="current">{{ $crumb['name'] }}</span>
                                @elseif ($index === 0)
                                    <a href="{{ route('public.share.web.show', ['token' => $token]) }}">{{ $crumb['name'] }}</a>
                                @else
                                    <a href="{{ route('public.share.web.folder', ['token' => $token, 'folder' => $crumb['id']]) }}">{{ $crumb['name'] }}</a>
                                @endif
                            @endforeach
                        </nav>
                    </div>

                    @if ($link->resource_type === 'folder')
                        @php
                            $searchAction = $isSubfolder
                                ? route('public.share.web.folder', ['token' => $token, 'folder' => $data['folder']->id])
                                : route('public.share.web.show', ['token' => $token]);
                        @endphp
                        <div class="toolbar-actions">
                            <form method="GET" action="{{ $searchAction }}" class="search-form">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="2" style="margin-right: 8px;">
                                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                                </svg>
                                <input type="text" name="search" value="{{ $search }}" class="input-clean" placeholder="ابحث في المجلد الحالي...">
                                <button type="submit" class="btn btn-gold" style="padding: 8px 14px; border-radius: 9px;">بحث</button>
                            </form>

                            <div class="view-toggle" aria-label="تبديل العرض">
                                <button type="button" class="toggle-btn active" id="btnTableView" onclick="setFilesView('table')">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
                                    جدول
                                </button>
                                <button type="button" class="toggle-btn" id="btnGridView" onclick="setFilesView('grid')">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                                    بطاقات
                                </button>
                            </div>
                        </div>
                    @endif
                </div>

                @if ($singleFile !== null)
                    @php
                        $cat = $brandingResolver->resolveFileCategory($singleFile->extension, $singleFile->mime_type);
                    @endphp
                    <div class="single-spotlight">
                        <div class="file-name-cell">
                            <span class="file-badge cat-{{ $cat }}" style="width: 58px; height: 58px; border-radius: 15px;">
                                {!! $renderCategoryIcon($cat) !!}
                            </span>
                            <div>
                                <div style="font-weight: 800; font-size: 17px; color: var(--brand-primary);">{{ $singleFile->original_name }}</div>
                                <div style="font-size: 13.5px; color: var(--text-muted); margin-top: 6px; display: flex; gap: 12px; flex-wrap: wrap;">
                                    <span>النوع: <span class="ext-chip">{{ strtoupper((string) ($singleFile->extension ?: $cat)) }}</span></span>
                                    <span>الحجم: <strong dir="ltr">{{ $brandingResolver->formatBytes((int) $singleFile->size) }}</strong></span>
                                    @if ($singleFile->updated_at)
                                        <span>آخر تعديل: <strong dir="ltr">{{ $singleFile->updated_at->format('Y-m-d H:i') }}</strong></span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            @if ($link->allow_view)
                                <a href="{{ route('public.share.web.view', ['token' => $token, 'file' => $singleFile->id]) }}" target="_blank" rel="noopener noreferrer" class="btn btn-gold">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    عرض الملف
                                </a>
                            @endif

                            @if ($allowDownload)
                                <a href="{{ route('public.share.web.download', ['token' => $token, 'file' => $singleFile->id]) }}" class="btn btn-primary">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                    تنزيل الملف
                                </a>
                            @else
                                <span class="badge badge-blue" style="color: var(--brand-primary); background: var(--brand-primary-light); border-color: var(--brand-primary-mid);">
                                    التنزيل غير مسموح
                                </span>
                            @endif
                        </div>
                    </div>
                @else
                    @if ($children->isNotEmpty())
                        <div class="section" style="border-bottom: 1px solid var(--border-color);">
                            <div class="section-head">
                                <h3 class="section-title">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="var(--brand-secondary)"><path d="M10 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2h-8l-2-2z"/></svg>
                                    المجلدات الفرعية
                                    <span class="count-pill">{{ $children->count() }}</span>
                                </h3>
                            </div>
                            <div class="folders-grid">
                                @foreach ($children as $child)
                                    <a href="{{ route('public.share.web.folder', ['token' => $token, 'folder' => $child->id]) }}" class="folder-card">
                                        <div class="folder-left">
                                            <div class="folder-icon">
                                                <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor">
                                                    <path d="M10 4H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2h-8l-2-2z"/>
                                                </svg>
                                            </div>
                                            <div class="folder-meta">
                                                <strong title="{{ $child->name }}">{{ $child->name }}</strong>
                                                <span>{{ (int) $child->children_count }} مجلد • {{ (int) $child->files_count }} ملف</span>
                                            </div>
                                        </div>
                                        <svg class="folder-arrow" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">
                                            <polyline points="15 18 9 12 15 6"/>
                                        </svg>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="section">
                        <div class="section-head">
                            <h3 class="section-title">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--brand-primary)" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                الملفات
                                <span class="count-pill">{{ $files?->total() ?? 0 }}</span>
                            </h3>
                        </div>

                        @if ($files === null || $files->isEmpty())
                            @if ($children->isEmpty())
                                <div class="empty-state">لا توجد مجلدات أو ملفات متاحة للعرض في هذا المسار.</div>
                            @else
                                <div class="empty-state">لا توجد ملفات مباشرة داخل هذا المجلد.</div>
                            @endif
                        @else
                            <div id="filesTableContainer" class="files-table-wrap">
                                <table class="files-table">
                                    <thead>
                                        <tr>
                                            <th>اسم الملف</th>
                                            <th>النوع</th>
                                            <th>الحجم</th>
                                            <th>آخر تعديل</th>
                                            <th>الإجراء</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($files->items() as $file)
                                            @php
                                                $cat = $brandingResolver->resolveFileCategory($file->extension, $file->mime_type);
                                            @endphp
                                            <tr>
                                                <td>
                                                    <div class="file-name-cell">
                                                        <span class="file-badge cat-{{ $cat }}">
                                                            {!! $renderCategoryIcon($cat) !!}
                                                        </span>
                                                        <strong style="color: var(--text-main); word-break: break-word;">{{ $file->original_name }}</strong>
                                                    </div>
                                                </td>
                                                <td><span class="ext-chip">{{ strtoupper((string) ($file->extension ?: $cat)) }}</span></td>
                                                <td><span dir="ltr" style="display: inline-block; font-weight: 600;">{{ $brandingResolver->formatBytes((int) $file->size) }}</span></td>
                                                <td><span dir="ltr" style="display: inline-block; color: var(--text-muted);">{{ $file->updated_at?->format('Y-m-d H:i') ?? '—' }}</span></td>
                                                <td>
                                                    <div style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                                        @if ($link->allow_view)
                                                            <a href="{{ route('public.share.web.view', ['token' => $token, 'file' => $file->id]) }}" target="_blank" rel="noopener noreferrer" class="btn btn-gold" style="padding: 7px 14px; font-size: 13px;">
                                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                                عرض
                                                            </a>
                                                        @endif
                                                        @if ($allowDownload)
                                                            <a href="{{ route('public.share.web.download', ['token' => $token, 'file' => $file->id]) }}" class="btn btn-primary" style="padding: 7px 14px; font-size: 13px;">
                                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                                                تنزيل
                                                            </a>
                                                        @elseif (! $link->allow_view)
                                                            <span style="font-size: 12px; color: var(--text-muted);">غير متاح</span>
                                                        @endif
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div id="filesGridContainer" class="files-cards-grid">
                                @foreach ($files->items() as $file)
                                    @php
                                        $cat = $brandingResolver->resolveFileCategory($file->extension, $file->mime_type);
                                    @endphp
                                    <div class="file-grid-card">
                                        <div class="file-name-cell">
                                            <span class="file-badge cat-{{ $cat }}">
                                                {!! $renderCategoryIcon($cat) !!}
                                            </span>
                                            <div style="min-width: 0;">
                                                <strong style="display: block; color: var(--brand-primary); font-size: 14px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $file->original_name }}">
                                                    {{ $file->original_name }}
                                                </strong>
                                                <div style="font-size: 12px; color: var(--text-muted); margin-top: 4px;">
                                                    <span dir="ltr">{{ $brandingResolver->formatBytes((int) $file->size) }}</span>
                                                    • <span dir="ltr">{{ $file->updated_at?->format('Y-m-d') ?? '—' }}</span>
                                                </div>
                                            </div>
                                        </div>

                                        <div style="display: flex; gap: 8px; padding-top: 10px; border-top: 1px solid #F1F5F9;">
                                            @if ($link->allow_view)
                                                <a href="{{ route('public.share.web.view', ['token' => $token, 'file' => $file->id]) }}" target="_blank" rel="noopener noreferrer" class="btn btn-gold" style="flex: 1; padding: 8px 10px; font-size: 13px;">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                    عرض
                                                </a>
                                            @endif
                                            @if ($allowDownload)
                                                <a href="{{ route('public.share.web.download', ['token' => $token, 'file' => $file->id]) }}" class="btn btn-primary" style="flex: 1; padding: 8px 10px; font-size: 13px;">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                                    تنزيل
                                                </a>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            @if ($files->hasPages())
                                <div class="pagination-wrap">
                                    @for ($p = 1; $p <= $files->lastPage(); $p++)
                                        @php
                                            $baseParams = ['token' => $token];
                                            if ($isSubfolder) {
                                                $baseParams['folder'] = $data['folder']->id;
                                            }
                                            $pageUrl = ($isSubfolder
                                                ? route('public.share.web.folder', $baseParams)
                                                : route('public.share.web.show', $baseParams))
                                                .'?page='.$p.($search ? '&search='.urlencode($search) : '');
                                        @endphp
                                        <a href="{{ $pageUrl }}" class="page-link {{ $files->currentPage() === $p ? 'active' : '' }}">{{ $p }}</a>
                                    @endfor
                                </div>
                            @endif
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </main>

    <footer class="footer">
        جميع الحقوق محفوظة &copy; {{ date('Y') }} <strong>{{ $org['name'] }}</strong> — بوابة مشاركة ملفات مؤمنة ومؤقتة
    </footer>

    <script>
        function setFilesView(mode) {
            var tableEl = document.getElementById('filesTableContainer');
            var gridEl = document.getElementById('filesGridContainer');
            var btnTable = document.getElementById('btnTableView');
            var btnGrid = document.getElementById('btnGridView');

            if (!tableEl || !gridEl) return;

            if (mode === 'grid') {
                tableEl.style.display = 'none';
                gridEl.style.display = 'grid';
                if (btnGrid) btnGrid.classList.add('active');
                if (btnTable) btnTable.classList.remove('active');
            } else {
                tableEl.style.display = 'block';
                gridEl.style.display = 'none';
                if (btnTable) btnTable.classList.add('active');
                if (btnGrid) btnGrid.classList.remove('active');
            }

            try {
                localStorage.setItem('wadi_share_view_mode', mode);
            } catch (e) {}
        }

        (function () {
            try {
                var saved = localStorage.getItem('wadi_share_view_mode');
                if (saved === 'grid' || saved === 'table') {
                    setFilesView(saved);
                }
            } catch (e) {}
        })();
    </script>
</body>
</html>
