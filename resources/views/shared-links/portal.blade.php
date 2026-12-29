@php
    $org = $data['organization'];
    $link = $data['shared_link'];
    $allowDownload = $data['allow_download'];
    $unlocked = $data['unlocked'];
    $breadcrumbs = $data['breadcrumbs'] ?? [];
    $children = $data['children'] ?? collect();
    $files = $data['files'] ?? null;
    $singleFile = $data['single_file'] ?? null;

    $parentUrl = null;
    if ($isSubfolder && count($breadcrumbs) >= 2) {
        $parentCrumb = $breadcrumbs[count($breadcrumbs) - 2];
        $parentUrl = count($breadcrumbs) === 2
            ? route('public.share.web.show', ['token' => $token])
            : route('public.share.web.folder', ['token' => $token, 'folder' => $parentCrumb['id']]);
    }

    $renderCategoryIcon = static function (string $category): string {
        return match ($category) {
            'pdf' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M9 15v-2h1.5a1 1 0 1 1 0 2H9z"/></svg>',
            'image' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
            'video' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="15" height="14" rx="2"/><polygon points="23 7 17 12 23 17 23 7"/></svg>',
            'audio' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/></svg>',
            'spreadsheet' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="3" y1="15" x2="21" y2="15"/><line x1="9" y1="3" x2="9" y2="21"/></svg>',
            'presentation' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h20"/><path d="M21 3v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V3"/><path d="m7 21 5-5 5 5"/></svg>',
            'archive' => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="21 8 21 21 3 21 3 8"/><rect x="1" y="3" width="22" height="5"/><line x1="10" y1="12" x2="14" y2="12"/></svg>',
            default => '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
        };
    };

    $totalFolders = $children->count();
    $totalFiles = $files?->total() ?? ($singleFile !== null ? 1 : 0);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $org['portal_title'] }} — {{ $org['name'] }}</title>
    @include('shared-links.partials.theme-head', ['orgColors' => $org['colors'] ?? []])
    <style>
        .portal-main {
            max-width: 1220px;
            width: 100%;
            margin: 28px auto 48px;
            padding: 0 20px;
            flex: 1;
        }
        .explorer-card {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 24px;
            overflow: hidden;
            box-shadow: var(--shadow-xs);
        }

        /* ── Password Gate Card ── */
        .password-card {
            max-width: 470px;
            margin: 48px auto;
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 24px;
            padding: 36px 28px;
            text-align: center;
            box-shadow: var(--shadow-sm);
        }
        .lock-avatar {
            width: 64px;
            height: 64px;
            border-radius: 18px;
            margin: 0 auto 18px;
            background: var(--brand-secondary-subtle);
            border: 1px solid rgba(205, 153, 51, 0.35);
            color: var(--brand-primary);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        html.dark .lock-avatar {
            background: var(--brand-primary-subtle);
            border-color: rgba(242, 190, 26, 0.35);
        }
        .wa-input {
            width: 100%;
            height: 44px;
            padding: 0 14px;
            border-radius: 12px;
            border: 1px solid var(--border-default);
            background: var(--bg-surface);
            color: var(--text-primary);
            font-size: 14px;
            font-family: inherit;
            outline: none;
            transition: border-color 0.16s ease, box-shadow 0.16s ease;
        }
        .wa-input:focus {
            border-color: var(--brand-secondary);
            box-shadow: 0 0 0 3px rgba(205, 153, 51, 0.22);
        }
        .error-text {
            background: var(--feedback-error-bg);
            color: var(--feedback-error-fg);
            border: 1px solid var(--feedback-error-border);
            border-radius: 12px;
            padding: 10px 14px;
            font-size: 13px;
            font-weight: 700;
            text-align: right;
        }

        /* ── ArchivePathBar (matching ArchivePathBar.tsx) ── */
        .path-bar {
            padding: 14px 22px;
            border-bottom: 1px solid var(--border-default);
            background: var(--bg-surface-alt);
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .up-btn {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            border: 1px solid var(--border-default);
            background: var(--bg-surface);
            color: var(--text-primary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            flex-shrink: 0;
            transition: all 0.16s ease;
        }
        .up-btn:hover:not(.disabled) {
            background: var(--brand-primary-subtle);
            color: var(--brand-primary);
            border-color: var(--brand-primary);
        }
        .up-btn.disabled {
            opacity: 0.45;
            color: var(--text-tertiary);
            cursor: not-allowed;
        }
        .breadcrumb-strip {
            flex: 1;
            min-width: 0;
            border-radius: 16px;
            border: 1px solid var(--border-default);
            background: var(--bg-surface);
            padding: 7px 14px;
            overflow-x: auto;
            white-space: nowrap;
            display: flex;
            align-items: center;
            gap: 6px;
            scrollbar-width: none;
        }
        .breadcrumb-strip::-webkit-scrollbar { display: none; }
        .crumb-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 9px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 700;
            color: var(--text-secondary);
            text-decoration: none;
            transition: background 0.15s ease, color 0.15s ease;
        }
        .crumb-link:hover {
            background: var(--brand-primary-subtle);
            color: var(--brand-primary);
        }
        .crumb-current {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 800;
            background: var(--brand-primary-subtle);
            color: var(--brand-primary);
        }
        .crumb-sep {
            color: var(--text-tertiary);
            display: inline-flex;
            align-items: center;
        }

        /* ── Search & Toolbar (matching ArchiveExplorer + ArchiveToolbar) ── */
        .toolbar-top {
            padding: 18px 22px 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }
        .search-wrap {
            position: relative;
            flex: 1;
            min-width: 240px;
            max-width: 420px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .search-input-box {
            position: relative;
            flex: 1;
        }
        .search-icon {
            position: absolute;
            right: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-tertiary);
            pointer-events: none;
        }
        .search-input {
            width: 100%;
            height: 40px;
            padding: 0 38px 0 12px;
            border-radius: 12px;
            border: 1px solid var(--border-default);
            background: var(--bg-surface-alt);
            color: var(--text-primary);
            font-size: 13px;
            font-family: inherit;
            outline: none;
            transition: border-color 0.16s ease, background 0.16s ease;
        }
        .search-input:focus {
            background: var(--bg-surface);
            border-color: var(--brand-secondary);
        }

        .toolbar-bar {
            padding: 16px 22px;
            border-bottom: 1px solid var(--border-default);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
        }
        .toolbar-title {
            margin: 0;
            font-size: 17px;
            font-weight: 800;
            color: var(--text-primary);
        }
        .toolbar-subtitle {
            margin: 4px 0 0;
            font-size: 12.5px;
            font-weight: 700;
            color: var(--text-tertiary);
        }

        .view-toggle {
            display: inline-flex;
            align-items: center;
            padding: 4px;
            border-radius: 12px;
            background: var(--bg-surface-alt);
            border: 1px solid var(--border-default);
            gap: 4px;
        }
        .toggle-btn {
            border: none;
            background: transparent;
            color: var(--text-tertiary);
            padding: 6px 12px;
            border-radius: 8px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            font-weight: 700;
            font-family: inherit;
            transition: all 0.15s ease;
        }
        .toggle-btn.active {
            background: var(--bg-surface);
            color: var(--brand-primary);
            box-shadow: var(--shadow-xs);
        }

        /* ── Explorer Body (Grid & Table matching ArchiveExplorerList.tsx) ── */
        .explorer-body {
            padding: 22px;
        }
        .section-heading {
            margin: 0 0 14px;
            font-size: 13.5px;
            font-weight: 800;
            color: var(--text-secondary);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .count-chip {
            padding: 2px 9px;
            border-radius: 9999px;
            background: var(--brand-primary-subtle);
            color: var(--brand-primary);
            font-size: 11px;
            font-weight: 800;
        }

        .items-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(235px, 1fr));
            gap: 16px;
        }
        .folder-card {
            border-radius: 16px;
            border: 1px solid var(--border-default);
            background: var(--bg-surface);
            padding: 16px;
            text-decoration: none;
            color: inherit;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 12px;
            transition: border-color 0.18s ease, background 0.18s ease, box-shadow 0.18s ease, transform 0.18s ease;
        }
        .folder-card:hover {
            border-color: var(--brand-primary);
            background: var(--brand-primary-subtle);
            box-shadow: var(--shadow-xs);
            transform: translateY(-2px);
        }
        .folder-card-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
        }
        .folder-card-name {
            margin: 0;
            font-size: 15px;
            font-weight: 800;
            color: var(--text-primary);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .folder-card:hover .folder-card-name {
            color: var(--brand-primary);
        }
        .folder-card-footer {
            padding-top: 10px;
            border-top: 1px solid var(--border-subtle);
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 11.5px;
            font-weight: 700;
            color: var(--text-tertiary);
        }

        /* ── File Cards & Extension Badges (matching ArchiveFileItem.tsx) ── */
        .file-card {
            border-radius: 16px;
            border: 1px solid var(--border-default);
            background: var(--bg-surface);
            padding: 16px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 12px;
            transition: border-color 0.18s ease, box-shadow 0.18s ease;
        }
        .file-card:hover {
            border-color: var(--brand-primary);
            box-shadow: var(--shadow-xs);
        }
        .file-tile {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            border: 1px solid var(--border-default);
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 2px;
            flex-shrink: 0;
        }
        .file-tile-ext {
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 0.4px;
            text-transform: uppercase;
            line-height: 1;
        }
        .cat-pdf { background: #fff1f2; color: #be123c; border-color: #fecdd3; }
        .cat-spreadsheet { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .cat-presentation { background: #fffbeb; color: #b45309; border-color: #fde68a; }
        .cat-document { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
        .cat-image { background: #faf5ff; color: #7e22ce; border-color: #e9d5ff; }
        .cat-video, .cat-audio { background: var(--brand-secondary-subtle); color: var(--text-accent); border-color: rgba(205, 153, 51, 0.35); }
        .cat-archive, .cat-file { background: var(--brand-primary-subtle); color: var(--brand-primary); border-color: var(--border-default); }

        html.dark .cat-pdf { background: rgba(136, 19, 55, 0.35); color: #fda4af; border-color: rgba(190, 18, 60, 0.45); }
        html.dark .cat-spreadsheet { background: rgba(6, 78, 59, 0.35); color: #6ee7b7; border-color: rgba(4, 120, 87, 0.45); }
        html.dark .cat-presentation { background: rgba(120, 53, 15, 0.35); color: #fcd34d; border-color: rgba(180, 83, 9, 0.45); }
        html.dark .cat-document { background: rgba(30, 58, 138, 0.35); color: #93c5fd; border-color: rgba(29, 78, 216, 0.45); }
        html.dark .cat-image { background: rgba(88, 28, 135, 0.35); color: #d8b4fe; border-color: rgba(126, 34, 206, 0.45); }

        .size-pill {
            padding: 3px 9px;
            border-radius: 9999px;
            background: var(--bg-surface-alt);
            border: 1px solid var(--border-default);
            font-size: 11px;
            font-weight: 700;
            color: var(--text-tertiary);
        }
        .file-actions-row {
            padding-top: 12px;
            border-top: 1px solid var(--border-subtle);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* ── Table View ── */
        .files-table-wrap {
            border: 1px solid var(--border-default);
            border-radius: 16px;
            overflow: hidden;
            background: var(--bg-surface);
        }
        .files-table {
            width: 100%;
            border-collapse: collapse;
        }
        .files-table th {
            background: var(--bg-surface-alt);
            color: var(--text-secondary);
            font-size: 12.5px;
            font-weight: 800;
            text-align: right;
            padding: 13px 16px;
            border-bottom: 1px solid var(--border-default);
        }
        .files-table td {
            padding: 13px 16px;
            border-bottom: 1px solid var(--border-subtle);
            font-size: 13.5px;
            vertical-align: middle;
        }
        .files-table tr:last-child td { border-bottom: none; }
        .files-table tbody tr:hover { background: var(--bg-surface-alt); }

        /* ── Empty State & Pagination ── */
        .empty-box {
            padding: 48px 20px;
            text-align: center;
            color: var(--text-tertiary);
        }
        .empty-box h4 {
            margin: 14px 0 6px;
            font-size: 15.5px;
            font-weight: 800;
            color: var(--text-primary);
        }
        .pagination-wrap {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin-top: 22px;
            flex-wrap: wrap;
        }
        .page-link {
            min-width: 36px;
            height: 36px;
            padding: 0 11px;
            border-radius: 10px;
            border: 1px solid var(--border-default);
            background: var(--bg-surface);
            color: var(--text-primary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            font-weight: 700;
            font-size: 13px;
            transition: all 0.15s ease;
        }
        .page-link:hover {
            background: var(--brand-secondary-subtle);
            border-color: var(--brand-secondary);
        }
        .page-link.active {
            background: var(--brand-primary);
            color: var(--brand-on-primary);
            border-color: var(--brand-primary);
        }

        .single-spotlight {
            padding: 26px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            flex-wrap: wrap;
        }

        @media (max-width: 760px) {
            .files-table-wrap { border: none; background: transparent; }
            .files-table thead { display: none; }
            .files-table, .files-table tbody, .files-table tr, .files-table td { display: block; width: 100%; }
            .files-table tr {
                border: 1px solid var(--border-default);
                border-radius: 16px;
                padding: 12px 14px;
                margin-bottom: 12px;
                background: var(--bg-surface);
            }
            .files-table td { border: none; padding: 5px 0; }
        }
    </style>
</head>
<body>
    @component('shared-links.partials.header', ['org' => $org])
        @if ($link->expires_at)
            <span class="wa-pill">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                    <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
                </svg>
                صالح حتى: <span dir="ltr">{{ $link->expires_at->format('Y-m-d H:i') }}</span>
            </span>
        @else
            <span class="wa-pill">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                    <path d="M18.178 8c5.096 0 5.096 8 0 8-5.095 0-7.133-8-12.739-8-4.585 0-4.585 8 0 8 5.606 0 7.644-8 12.74-8z"/>
                </svg>
                صلاحية مفتوحة
            </span>
        @endif
        @if ($allowDownload)
            <span class="wa-pill wa-pill-gold">العرض والتنزيل مسموح</span>
        @else
            <span class="wa-pill">للعرض فقط</span>
        @endif
        <span
            id="waLiveBadge"
            class="wa-pill wa-pill-live"
            title="تحديث تلقائي مباشر لحالة الرابط والمحتويات"
        >
            <span class="wa-live-dot" aria-hidden="true"></span>
            <span id="waLiveBadgeText">مباشر</span>
        </span>
    @endcomponent

    <main
        class="portal-main"
        id="shareLiveMain"
        data-live-url="{{ $liveState['live_url'] ?? route('public.share.web.live', ['token' => $token]) }}"
        data-live-version="{{ $liveState['version'] ?? '' }}"
        data-share-status="{{ $liveState['status'] ?? ($unlocked ? 'active' : 'locked') }}"
        data-expires-at="{{ $liveState['expires_at'] ?? ($link->expires_at?->toISOString() ?? '') }}"
        data-server-time="{{ $liveState['server_time'] ?? now()->toISOString() }}"
    >
        @if (! $unlocked)
            <div class="password-card">
                <div class="lock-avatar">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                        <rect x="3" y="11" width="18" height="11" rx="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                </div>
                <h2 style="margin: 0 0 8px; font-size: 20px; font-weight: 800; color: var(--text-primary);">هذا الرابط محمي بكلمة مرور</h2>
                <p style="margin: 0 0 22px; font-size: 13.5px; color: var(--text-tertiary); line-height: 1.75;">
                    أدخل كلمة المرور المقدمة من المرسل لعرض واستعراض الملفات والمجلدات المشاركة.
                </p>

                <form method="POST" action="{{ route('public.share.web.verify-password', ['token' => $token]) }}">
                    @csrf
                    <div style="display: flex; flex-direction: column; gap: 12px;">
                        <input type="password" name="password" class="wa-input" placeholder="أدخل كلمة المرور..." required autofocus>
                        @error('password')
                            <div class="error-text">{{ $message }}</div>
                        @enderror
                        <button type="submit" class="wa-btn wa-btn-primary" style="height: 44px; font-size: 14px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 9.9-1"/>
                            </svg>
                            تحقق وفتح المشاركة
                        </button>
                    </div>
                </form>
            </div>
        @else
            <div class="explorer-card">
                {{-- ArchivePathBar (matching ArchivePathBar.tsx) --}}
                <div class="path-bar">
                    @if ($parentUrl !== null)
                        <a href="{{ $parentUrl }}" class="up-btn" title="الرجوع للمجلد الأعلى" aria-label="الرجوع للمجلد الأعلى">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>
                            </svg>
                        </a>
                    @else
                        <span class="up-btn disabled" title="أنت في المستوى الأعلى">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                <line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>
                            </svg>
                        </span>
                    @endif

                    <nav class="breadcrumb-strip" aria-label="Breadcrumb">
                        @foreach ($breadcrumbs as $index => $crumb)
                            @if ($index > 0)
                                <span class="crumb-sep">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                        <polyline points="15 18 9 12 15 6"/>
                                    </svg>
                                </span>
                            @endif

                            @if ($index === count($breadcrumbs) - 1)
                                <span class="crumb-current">
                                    @if ($index === 0)
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                                            <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>
                                        </svg>
                                    @endif
                                    <span>{{ $crumb['name'] }}</span>
                                </span>
                            @elseif ($index === 0)
                                <a href="{{ route('public.share.web.show', ['token' => $token]) }}" class="crumb-link">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                                        <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>
                                    </svg>
                                    <span>{{ $crumb['name'] }}</span>
                                </a>
                            @else
                                <a href="{{ route('public.share.web.folder', ['token' => $token, 'folder' => $crumb['id']]) }}" class="crumb-link">
                                    <span>{{ $crumb['name'] }}</span>
                                </a>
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
                    <div class="toolbar-top">
                        <form method="GET" action="{{ $searchAction }}" class="search-wrap">
                            <div class="search-input-box">
                                <svg class="search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                                </svg>
                                <input type="text" name="search" value="{{ $search }}" class="search-input" placeholder="ابحث في المجلدات والملفات...">
                            </div>
                            <button type="submit" class="wa-btn wa-btn-primary" style="height: 40px;">بحث</button>
                        </form>
                    </div>
                @endif

                {{-- ArchiveToolbar --}}
                <div class="toolbar-bar">
                    <div>
                        <h2 class="toolbar-title">
                            {{ $link->title ?: ($data['folder']->name ?? $singleFile?->original_name ?? 'محتويات المشاركة') }}
                        </h2>
                        <p class="toolbar-subtitle">
                            @if ($singleFile !== null)
                                ملف واحد مشارك
                            @else
                                {{ $totalFolders }} {{ $totalFolders === 1 ? 'مجلد' : 'مجلدات' }} &bull; {{ $totalFiles }} {{ $totalFiles === 1 ? 'ملف' : 'ملفات' }}
                            @endif
                        </p>
                    </div>

                    @if ($link->resource_type === 'folder' && $files !== null && $files->isNotEmpty())
                        <div class="view-toggle" aria-label="تبديل العرض">
                            <button type="button" class="toggle-btn active" id="btnGridView" onclick="setFilesView('grid')">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                                بطاقات
                            </button>
                            <button type="button" class="toggle-btn" id="btnTableView" onclick="setFilesView('table')">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>
                                جدول
                            </button>
                        </div>
                    @endif
                </div>

                @if ($singleFile !== null)
                    @php
                        $cat = $brandingResolver->resolveFileCategory($singleFile->extension, $singleFile->mime_type);
                        $extLabel = strtoupper((string) ($singleFile->extension ?: $cat));
                    @endphp
                    <div class="single-spotlight">
                        <div style="display: flex; align-items: center; gap: 14px; min-width: 0; flex: 1;">
                            <span class="file-tile cat-{{ $cat }}" style="width: 60px; height: 60px; border-radius: 16px;">
                                {!! $renderCategoryIcon($cat) !!}
                                <span class="file-tile-ext">{{ substr($extLabel, 0, 4) }}</span>
                            </span>
                            <div style="min-width: 0;">
                                <div style="font-weight: 800; font-size: 16.5px; color: var(--text-primary); word-break: break-word;">{{ $singleFile->original_name }}</div>
                                <div style="font-size: 12.5px; color: var(--text-tertiary); margin-top: 6px; display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
                                    <span class="size-pill" dir="ltr">{{ $brandingResolver->formatBytes((int) $singleFile->size) }}</span>
                                    @if ($singleFile->updated_at)
                                        <span>آخر تعديل: <strong dir="ltr">{{ $singleFile->updated_at->format('Y-m-d H:i') }}</strong></span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                            @if ($link->allow_view)
                                <a href="{{ route('public.share.web.view', ['token' => $token, 'file' => $singleFile->id]) }}" target="_blank" rel="noopener noreferrer" class="wa-btn wa-btn-outline">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    معاينة
                                </a>
                            @endif

                            @if ($allowDownload)
                                <a href="{{ route('public.share.web.download', ['token' => $token, 'file' => $singleFile->id]) }}" class="wa-btn wa-btn-primary">
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                    تنزيل الملف
                                </a>
                            @else
                                <span class="wa-pill">التنزيل غير مسموح</span>
                            @endif
                        </div>
                    </div>
                @else
                    <div class="explorer-body">
                        @if ($children->isEmpty() && ($files === null || $files->isEmpty()))
                            <div class="empty-box">
                                @include('shared-links.partials.folder-icon', ['sizePx' => 64, 'gradKey' => 'empty', 'hasContents' => false])
                                <h4>لا توجد مجلدات أو ملفات متاحة للعرض في هذا المسار</h4>
                                <p style="margin: 0; font-size: 13px;">يمكنك تجربة كلمة بحث أخرى أو العودة إلى المجلد الرئيسي للمشاركة.</p>
                            </div>
                        @else
                            @if ($children->isNotEmpty())
                                <h3 class="section-heading">
                                    <span>المجلدات</span>
                                    <span class="count-chip">{{ $children->count() }}</span>
                                </h3>
                                <div class="items-grid" style="margin-bottom: {{ ($files !== null && $files->isNotEmpty()) ? '26px' : '0' }};">
                                    @foreach ($children as $child)
                                        @php
                                            $childCount = (int) $child->children_count;
                                            $fileCount = (int) $child->files_count;
                                        @endphp
                                        <a href="{{ route('public.share.web.folder', ['token' => $token, 'folder' => $child->id]) }}" class="folder-card">
                                            <div class="folder-card-top">
                                                @include('shared-links.partials.folder-icon', [
                                                    'sizePx' => 60,
                                                    'gradKey' => 'sub'.$loop->index,
                                                    'hasContents' => ($childCount + $fileCount) > 0,
                                                ])
                                                <span class="size-pill">{{ $childCount }} مجلد &bull; {{ $fileCount }} ملف</span>
                                            </div>
                                            <div>
                                                <h3 class="folder-card-name" title="{{ $child->name }}">{{ $child->name }}</h3>
                                            </div>
                                            <div class="folder-card-footer">
                                                <span>فتح المجلد</span>
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3">
                                                    <polyline points="15 18 9 12 15 6"/>
                                                </svg>
                                            </div>
                                        </a>
                                    @endforeach
                                </div>
                            @endif

                            @if ($files !== null && $files->isNotEmpty())
                                <h3 class="section-heading">
                                    <span>الملفات</span>
                                    <span class="count-chip">{{ $files->total() }}</span>
                                </h3>

                                {{-- Grid View (default, matching ArchiveExplorer.tsx) --}}
                                <div id="filesGridContainer" class="items-grid">
                                    @foreach ($files->items() as $file)
                                        @php
                                            $cat = $brandingResolver->resolveFileCategory($file->extension, $file->mime_type);
                                            $extLabel = strtoupper((string) ($file->extension ?: $cat));
                                        @endphp
                                        <div class="file-card">
                                            <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 10px;">
                                                <span class="file-tile cat-{{ $cat }}">
                                                    {!! $renderCategoryIcon($cat) !!}
                                                    <span class="file-tile-ext">{{ substr($extLabel, 0, 4) }}</span>
                                                </span>
                                                <span class="size-pill" dir="ltr">{{ $brandingResolver->formatBytes((int) $file->size) }}</span>
                                            </div>

                                            <div style="min-width: 0;">
                                                <h3 class="folder-card-name" style="margin-bottom: 4px;" title="{{ $file->original_name }}">
                                                    {{ $file->original_name }}
                                                </h3>
                                                <p style="margin: 0; font-size: 11.5px; color: var(--text-tertiary); font-weight: 700;">
                                                    آخر تعديل: <span dir="ltr">{{ $file->updated_at?->format('Y-m-d H:i') ?? '—' }}</span>
                                                </p>
                                            </div>

                                            <div class="file-actions-row">
                                                @if ($link->allow_view)
                                                    <a href="{{ route('public.share.web.view', ['token' => $token, 'file' => $file->id]) }}" target="_blank" rel="noopener noreferrer" class="wa-btn wa-btn-outline" style="flex: 1; height: 36px; font-size: 12px;">
                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                        عرض
                                                    </a>
                                                @endif
                                                @if ($allowDownload)
                                                    <a href="{{ route('public.share.web.download', ['token' => $token, 'file' => $file->id]) }}" class="wa-btn wa-btn-primary" style="flex: 1; height: 36px; font-size: 12px;">
                                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                                        تنزيل
                                                    </a>
                                                @elseif (! $link->allow_view)
                                                    <span style="font-size: 12px; color: var(--text-tertiary);">غير متاح</span>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                {{-- Table View --}}
                                <div id="filesTableContainer" class="files-table-wrap" style="display: none;">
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
                                                    $extLabel = strtoupper((string) ($file->extension ?: $cat));
                                                @endphp
                                                <tr>
                                                    <td>
                                                        <div style="display: flex; align-items: center; gap: 12px;">
                                                            <span class="file-tile cat-{{ $cat }}" style="width: 42px; height: 42px; border-radius: 12px;">
                                                                {!! $renderCategoryIcon($cat) !!}
                                                            </span>
                                                            <strong style="color: var(--text-primary); word-break: break-word;">{{ $file->original_name }}</strong>
                                                        </div>
                                                    </td>
                                                    <td><span class="size-pill">{{ $extLabel }}</span></td>
                                                    <td><span dir="ltr" style="font-weight: 700;">{{ $brandingResolver->formatBytes((int) $file->size) }}</span></td>
                                                    <td><span dir="ltr" style="color: var(--text-tertiary);">{{ $file->updated_at?->format('Y-m-d H:i') ?? '—' }}</span></td>
                                                    <td>
                                                        <div style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                                            @if ($link->allow_view)
                                                                <a href="{{ route('public.share.web.view', ['token' => $token, 'file' => $file->id]) }}" target="_blank" rel="noopener noreferrer" class="wa-btn wa-btn-outline" style="height: 34px; padding: 0 12px; font-size: 12px;">
                                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                                    عرض
                                                                </a>
                                                            @endif
                                                            @if ($allowDownload)
                                                                <a href="{{ route('public.share.web.download', ['token' => $token, 'file' => $file->id]) }}" class="wa-btn wa-btn-primary" style="height: 34px; padding: 0 12px; font-size: 12px;">
                                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                                                    تنزيل
                                                                </a>
                                                            @elseif (! $link->allow_view)
                                                                <span style="font-size: 12px; color: var(--text-tertiary);">غير متاح</span>
                                                            @endif
                                                        </div>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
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
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </main>

    @include('shared-links.partials.footer', ['org' => $org])

    <div id="waLiveToast" class="wa-live-toast" role="status" aria-live="polite" hidden>
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">
            <polyline points="20 6 9 17 4 12"/>
        </svg>
        <span id="waLiveToastText">تم تحديث المحتويات والصلاحيات تلقائياً</span>
    </div>

    <script>
        function setFilesView(mode) {
            var tableEl = document.getElementById('filesTableContainer');
            var gridEl = document.getElementById('filesGridContainer');
            var btnTable = document.getElementById('btnTableView');
            var btnGrid = document.getElementById('btnGridView');

            if (!tableEl || !gridEl) return;

            if (mode === 'table') {
                gridEl.style.display = 'none';
                tableEl.style.display = 'block';
                if (btnTable) btnTable.classList.add('active');
                if (btnGrid) btnGrid.classList.remove('active');
            } else {
                tableEl.style.display = 'none';
                gridEl.style.display = 'grid';
                if (btnGrid) btnGrid.classList.add('active');
                if (btnTable) btnTable.classList.remove('active');
            }

            try {
                localStorage.setItem('wadi_share_view_mode', mode);
            } catch (e) {}
        }

        function restoreSavedFilesView() {
            try {
                var saved = localStorage.getItem('wadi_share_view_mode');
                if (saved === 'table' || saved === 'grid') {
                    setFilesView(saved);
                }
            } catch (e) {}
        }

        restoreSavedFilesView();

        (function () {
            if (window.__wadiShareLiveInitialized) return;
            window.__wadiShareLiveInitialized = true;

            var POLL_INTERVAL_MS = 3000;
            var state = {
                liveUrl: '',
                version: '',
                status: 'active',
                expiresAtMs: null,
                serverSkewMs: 0,
                stopped: false,
                syncInFlight: false,
                pendingRefresh: false,
                expiryTriggered: false,
                toastTimer: null,
                pollTimer: null,
                countdownTimer: null
            };

            function readStateFromDom() {
                var mainEl = document.getElementById('shareLiveMain');
                if (!mainEl) {
                    state.stopped = true;
                    return false;
                }

                state.liveUrl = mainEl.getAttribute('data-live-url') || '';
                state.version = mainEl.getAttribute('data-live-version') || '';
                state.status = mainEl.getAttribute('data-share-status') || 'active';

                var rawExpires = mainEl.getAttribute('data-expires-at') || '';
                var parsedExpires = rawExpires ? Date.parse(rawExpires) : NaN;
                state.expiresAtMs = Number.isFinite(parsedExpires) ? parsedExpires : null;
                state.expiryTriggered = false;

                var rawServerTime = mainEl.getAttribute('data-server-time') || '';
                var parsedServer = rawServerTime ? Date.parse(rawServerTime) : NaN;
                if (Number.isFinite(parsedServer)) {
                    state.serverSkewMs = parsedServer - Date.now();
                }

                return state.liveUrl !== '';
            }

            function setLiveIndicator(reconnecting) {
                var badge = document.getElementById('waLiveBadge');
                var textEl = document.getElementById('waLiveBadgeText');
                if (!badge || !textEl) return;

                if (reconnecting) {
                    badge.classList.add('is-reconnecting');
                    textEl.textContent = 'جاري إعادة الاتصال...';
                } else {
                    badge.classList.remove('is-reconnecting');
                    renderCountdown();
                }
            }

            function pad2(n) {
                return n < 10 ? '0' + n : String(n);
            }

            function renderCountdown() {
                var textEl = document.getElementById('waLiveBadgeText');
                var badge = document.getElementById('waLiveBadge');
                if (!textEl || (badge && badge.classList.contains('is-reconnecting'))) return;

                if (state.expiresAtMs === null) {
                    textEl.textContent = 'مباشر';
                    return;
                }

                var remainingSec = Math.max(0, Math.floor((state.expiresAtMs - (Date.now() + state.serverSkewMs)) / 1000));

                if (remainingSec <= 0) {
                    textEl.textContent = 'انتهت المدة';
                    if (!state.expiryTriggered && !state.stopped) {
                        state.expiryTriggered = true;
                        syncNow();
                    }
                    return;
                }

                if (remainingSec < 86400) {
                    var hrs = Math.floor(remainingSec / 3600);
                    var mins = Math.floor((remainingSec % 3600) / 60);
                    var secs = remainingSec % 60;
                    textEl.textContent = 'مباشر · ' + pad2(hrs) + ':' + pad2(mins) + ':' + pad2(secs);
                } else {
                    textEl.textContent = 'مباشر';
                }
            }

            function showToast(message) {
                var toast = document.getElementById('waLiveToast');
                var textEl = document.getElementById('waLiveToastText');
                if (!toast || !textEl) return;

                textEl.textContent = message || 'تم تحديث المحتويات والصلاحيات تلقائياً';
                toast.hidden = false;

                if (state.toastTimer) {
                    clearTimeout(state.toastTimer);
                }
                state.toastTimer = setTimeout(function () {
                    toast.hidden = true;
                }, 2800);
            }

            function isTypingInSearch() {
                var active = document.activeElement;
                return active && active.tagName === 'INPUT' && active.getAttribute('name') === 'search';
            }

            function attachSearchHooks() {
                var searchInput = document.querySelector('input[name="search"]');
                if (!searchInput || searchInput.dataset.waLiveBound) return;
                searchInput.dataset.waLiveBound = '1';

                searchInput.addEventListener('blur', function () {
                    if (state.pendingRefresh && !state.stopped) {
                        state.pendingRefresh = false;
                        applyLiveHtmlUpdate('active');
                    }
                });
            }

            async function applyLiveHtmlUpdate(nextStatus) {
                if (state.stopped) return;

                if (nextStatus === 'active' && isTypingInSearch()) {
                    state.pendingRefresh = true;
                    return;
                }

                try {
                    var pageRes = await fetch(window.location.href, {
                        method: 'GET',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            'X-Share-Live-Sync': '1',
                            'Accept': 'text/html'
                        }
                    });

                    var html = await pageRes.text();
                    var doc = new DOMParser().parseFromString(html, 'text/html');

                    var nextHeader = doc.querySelector('header.wa-header');
                    var currentHeader = document.querySelector('header.wa-header');
                    var nextMain = doc.querySelector('#shareLiveMain') || doc.querySelector('main');
                    var currentMain = document.getElementById('shareLiveMain') || document.querySelector('main');

                    if (!nextMain || !currentMain) {
                        window.location.reload();
                        return;
                    }

                    if (doc.title) {
                        document.title = doc.title;
                    }
                    if (nextHeader && currentHeader) {
                        currentHeader.replaceWith(nextHeader);
                    }
                    currentMain.replaceWith(nextMain);

                    if (!doc.querySelector('#shareLiveMain')) {
                        stopLiveSync();
                        return;
                    }

                    readStateFromDom();
                    restoreSavedFilesView();
                    attachSearchHooks();
                    renderCountdown();

                    if (nextStatus === 'locked') {
                        showToast('تم تفعيل أو تحديث كلمة مرور الرابط');
                    } else {
                        showToast('تم تحديث المحتويات والصلاحيات تلقائياً');
                    }
                } catch (e) {
                    setLiveIndicator(true);
                }
            }

            function stopLiveSync() {
                state.stopped = true;
                if (state.pollTimer) clearInterval(state.pollTimer);
                if (state.countdownTimer) clearInterval(state.countdownTimer);
            }

            async function syncNow() {
                if (state.stopped || state.syncInFlight || !state.liveUrl) return;
                state.syncInFlight = true;

                try {
                    var checkUrl = new URL(state.liveUrl, window.location.origin);
                    if (state.version) {
                        checkUrl.searchParams.set('v', state.version);
                    }

                    var res = await fetch(checkUrl.toString(), {
                        method: 'GET',
                        credentials: 'same-origin',
                        cache: 'no-store',
                        headers: {
                            'Accept': 'application/json'
                        }
                    });

                    if (res.status === 429) {
                        setLiveIndicator(false);
                        return;
                    }

                    if (!res.ok) {
                        setLiveIndicator(true);
                        return;
                    }

                    var json = await res.json();
                    var payload = json && json.data ? json.data : null;
                    if (!payload) return;

                    if (payload.server_time) {
                        var parsedServer = Date.parse(payload.server_time);
                        if (Number.isFinite(parsedServer)) {
                            state.serverSkewMs = parsedServer - Date.now();
                        }
                    }

                    if (payload.expires_at) {
                        var parsedExp = Date.parse(payload.expires_at);
                        state.expiresAtMs = Number.isFinite(parsedExp) ? parsedExp : null;
                    } else {
                        state.expiresAtMs = null;
                    }

                    setLiveIndicator(false);

                    if (payload.changed) {
                        await applyLiveHtmlUpdate(payload.status || 'active');
                    } else if (payload.status === 'error') {
                        stopLiveSync();
                    }
                } catch (e) {
                    setLiveIndicator(true);
                } finally {
                    state.syncInFlight = false;
                }
            }

            if (!readStateFromDom()) return;
            attachSearchHooks();
            renderCountdown();

            state.countdownTimer = setInterval(renderCountdown, 1000);
            state.pollTimer = setInterval(function () {
                if (!document.hidden) {
                    syncNow();
                }
            }, POLL_INTERVAL_MS);

            document.addEventListener('visibilitychange', function () {
                if (!document.hidden && !state.stopped) {
                    renderCountdown();
                    syncNow();
                }
            });

            window.addEventListener('online', function () {
                if (!state.stopped) {
                    syncNow();
                }
            });
        })();
    </script>
</body>
</html>
