@if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
    @vite(['resources/css/fonts.css'])
@else
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Almarai:wght@300;400;700;800&display=swap" rel="stylesheet">
@endif
<script>
    (function () {
        try {
            var stored = localStorage.getItem('wadi-alain-theme');
            var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
            var active = stored === 'dark' || (stored !== 'light' && prefersDark);
            if (active) {
                document.documentElement.classList.add('dark');
            }
        } catch (e) {}
    })();
</script>
<style>
    :root {
        /* ── Color System — Light Theme (Figma Source of Truth) ── */
        --bg-canvas: #f8f7f2;
        --bg-surface: #ffffff;
        --bg-surface-alt: #f7f7fa;
        --bg-muted: #efeff4;

        --text-primary: #20213a;
        --text-secondary: #4b4d68;
        --text-tertiary: #6e6e86;
        --text-accent: #8f6b24;

        --brand-primary: {{ $orgColors['primary'] ?? '#020066' }};
        --brand-primary-hover: #26267d;
        --brand-primary-pressed: #000042;
        --brand-primary-subtle: #f2f2f7;
        --brand-on-primary: #ffffff;

        --brand-secondary: {{ $orgColors['secondary'] ?? '#cd9933' }};
        --brand-secondary-hover: #ad822b;
        --brand-secondary-pressed: #8f6b24;
        --brand-secondary-subtle: #fbf7ef;
        --brand-on-secondary: #000029;

        --border-default: #e2e2ea;
        --border-subtle: #e3e0d7;
        --border-strong: #9c9cb0;

        --feedback-success-fg: #1f5c42;
        --feedback-success-bg: #e8f3ee;
        --feedback-success-border: #8ccbae;

        --feedback-error-fg: #8c2a22;
        --feedback-error-bg: #faebe9;
        --feedback-error-border: #e9a39c;

        --grid-stroke: rgba(2, 0, 102, 0.055);
        --header-bg: rgba(255, 255, 255, 0.9);
        --shadow-xs: 0 1px 2px rgba(15, 23, 42, 0.05);
        --shadow-sm: 0 6px 20px -6px rgba(2, 0, 102, 0.08);
    }

    html.dark {
        color-scheme: dark;
        --bg-canvas: #161618;
        --bg-surface: #1f1f23;
        --bg-surface-alt: #26262b;
        --bg-muted: #2e2e34;

        --text-primary: #ffffff;
        --text-secondary: #e4e4e7;
        --text-tertiary: #b4b4bc;
        --text-accent: #f7d358;

        --brand-primary: #f2be1a;
        --brand-primary-hover: #facc15;
        --brand-primary-pressed: #d4a30e;
        --brand-primary-subtle: #2c2716;
        --brand-on-primary: #141416;

        --brand-secondary: #d4d4d8;
        --brand-secondary-hover: #e4e4e7;
        --brand-secondary-pressed: #a1a1aa;
        --brand-secondary-subtle: #2a2a30;
        --brand-on-secondary: #141416;

        --border-default: #313138;
        --border-subtle: #26262c;
        --border-strong: #4a4a54;

        --feedback-success-fg: #6ee7b7;
        --feedback-success-bg: #13261d;
        --feedback-success-border: #1f4d38;

        --feedback-error-fg: #fca5a5;
        --feedback-error-bg: #2c1618;
        --feedback-error-border: #5e272b;

        --grid-stroke: rgba(255, 255, 255, 0.045);
        --header-bg: rgba(31, 31, 35, 0.9);
        --shadow-xs: 0 1px 2px rgba(0, 0, 0, 0.25);
        --shadow-sm: 0 10px 26px -8px rgba(0, 0, 0, 0.45);
    }

    * { box-sizing: border-box; }
    html { scroll-behavior: smooth; }
    body {
        margin: 0;
        font-family: 'Almarai', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif;
        background-color: var(--bg-canvas);
        background-image:
            linear-gradient(to right, var(--grid-stroke) 1px, transparent 1px),
            linear-gradient(to bottom, var(--grid-stroke) 1px, transparent 1px);
        background-size: 80px 80px;
        color: var(--text-primary);
        min-height: 100vh;
        display: flex;
        flex-direction: column;
        transition: background-color 0.2s ease, color 0.2s ease;
    }

    /* ── Public Header (matching PublicHeader.tsx) ── */
    .wa-header {
        position: sticky;
        top: 0;
        z-index: 40;
        width: 100%;
        border-bottom: 1px solid var(--border-subtle);
        background-color: var(--header-bg);
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        transition: background-color 0.2s ease, border-color 0.2s ease;
    }
    .wa-header-inner {
        max-width: 1280px;
        margin: 0 auto;
        padding: 10px 20px;
        min-height: 78px;
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        align-items: center;
        gap: 16px;
    }
    .wa-brand {
        display: flex;
        align-items: center;
        gap: 11px;
        text-decoration: none;
        min-width: 0;
    }
    .wa-brand-ar {
        justify-self: start;
        text-align: right;
    }
    .wa-brand-en {
        justify-self: end;
        text-align: left;
    }
    .wa-logo-tile {
        width: 46px;
        height: 46px;
        border-radius: 15px;
        background: #ffffff;
        border: 1px solid var(--border-subtle);
        padding: 5px;
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: var(--shadow-xs);
        flex-shrink: 0;
        overflow: hidden;
    }
    html.dark .wa-logo-tile {
        border-color: rgba(242, 190, 26, 0.35);
    }
    .wa-logo-tile img {
        width: 100%;
        height: 100%;
        object-fit: contain;
    }
    .wa-brand-text {
        display: flex;
        flex-direction: column;
        gap: 2px;
        min-width: 0;
    }
    .wa-brand-title {
        margin: 0;
        font-size: 15px;
        font-weight: 800;
        color: var(--text-primary);
        line-height: 1.25;
    }
    .wa-brand-title-en {
        font-size: 11.5px;
        letter-spacing: 0.01em;
    }
    .wa-brand-subtitle {
        margin: 0;
        font-size: 11.5px;
        font-weight: 700;
        color: var(--text-accent);
        display: inline-flex;
        align-items: center;
        gap: 5px;
        line-height: 1.25;
    }
    .wa-header-actions {
        justify-self: center;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        flex-wrap: wrap;
        padding: 5px 8px;
        border-radius: 16px;
        background: var(--bg-surface-alt);
        border: 1px solid var(--border-subtle);
    }
    @media (max-width: 1120px) {
        .wa-header-inner {
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            gap: 12px 16px;
        }
        .wa-brand-ar {
            order: 1;
            justify-self: start;
        }
        .wa-brand-en {
            order: 2;
            justify-self: end;
        }
        .wa-header-actions {
            order: 3;
            grid-column: 1 / -1;
            justify-self: center;
        }
    }
    @media (max-width: 680px) {
        .wa-header-inner {
            grid-template-columns: 1fr;
            justify-items: center;
            text-align: center;
        }
        .wa-brand-ar,
        .wa-brand-en {
            justify-self: center;
        }
        .wa-logo-tile {
            width: 40px;
            height: 40px;
            border-radius: 12px;
        }
        .wa-brand-title {
            font-size: 14px;
        }
        .wa-brand-title-en {
            font-size: 11px;
        }
    }
    .wa-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 12px;
        border-radius: 9999px;
        font-size: 12px;
        font-weight: 700;
        border: 1px solid var(--border-default);
        background: var(--bg-surface-alt);
        color: var(--text-secondary);
        white-space: nowrap;
    }
    .wa-pill-gold {
        background: var(--brand-secondary-subtle);
        border-color: rgba(205, 153, 51, 0.35);
        color: var(--text-accent);
    }
    html.dark .wa-pill-gold {
        background: var(--brand-primary-subtle);
        border-color: rgba(242, 190, 26, 0.35);
        color: var(--brand-primary);
    }
    .wa-pill-success {
        background: var(--feedback-success-bg);
        border-color: var(--feedback-success-border);
        color: var(--feedback-success-fg);
    }
    .wa-pill-error {
        background: var(--feedback-error-bg);
        border-color: var(--feedback-error-border);
        color: var(--feedback-error-fg);
    }
    .wa-theme-btn {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        border: 1px solid var(--border-default);
        background: var(--bg-surface);
        color: var(--text-secondary);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.16s ease;
    }
    .wa-theme-btn:hover {
        background: var(--brand-secondary-subtle);
        color: var(--brand-primary);
        border-color: var(--brand-secondary);
    }
    .wa-icon-sun { display: none; color: #f5c62c; }
    .wa-icon-moon { display: block; }
    html.dark .wa-icon-sun { display: block; }
    html.dark .wa-icon-moon { display: none; }

    /* ── Shared Buttons matching ui/button.tsx ── */
    .wa-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 9px 16px;
        border-radius: 12px;
        font-size: 13px;
        font-weight: 700;
        font-family: inherit;
        cursor: pointer;
        text-decoration: none;
        border: 1px solid transparent;
        transition: all 0.16s ease;
        white-space: nowrap;
        user-select: none;
    }
    .wa-btn-primary {
        background: var(--brand-primary);
        color: var(--brand-on-primary);
        box-shadow: var(--shadow-xs);
    }
    .wa-btn-primary:hover {
        background: var(--brand-primary-hover);
    }
    .wa-btn-outline {
        background: var(--bg-surface);
        color: var(--text-primary);
        border-color: var(--border-default);
        box-shadow: var(--shadow-xs);
    }
    .wa-btn-outline:hover {
        background: var(--brand-secondary-subtle);
        border-color: rgba(205, 153, 51, 0.45);
        color: var(--brand-primary);
    }
    .wa-btn-secondary {
        background: var(--brand-primary-subtle);
        color: var(--brand-primary);
        border-color: var(--border-default);
    }
    .wa-btn-secondary:hover {
        opacity: 0.9;
    }

    /* ── Public Footer matching PublicFooter.tsx ── */
    .wa-footer {
        border-top: 1px solid var(--border-subtle);
        background: var(--bg-surface);
        color: var(--text-tertiary);
        margin-top: auto;
    }
    .wa-footer-inner {
        max-width: 1220px;
        margin: 0 auto;
        padding: 18px 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        font-size: 12px;
        font-weight: 700;
    }
    .wa-footer-col {
        display: flex;
        flex-direction: column;
        gap: 3px;
    }
    .wa-footer-title {
        color: var(--text-primary);
        font-weight: 800;
    }
    .wa-footer-sub {
        color: var(--text-accent);
        font-size: 11.5px;
        font-weight: 700;
    }
    .wa-footer-en {
        text-align: left;
    }
    @media (max-width: 720px) {
        .wa-footer-en {
            text-align: right;
        }
    }

    /* ── Live Real-Time Status & Toast ── */
    .wa-pill-live {
        background: var(--feedback-success-bg);
        border-color: var(--feedback-success-border);
        color: var(--feedback-success-fg);
    }
    .wa-pill-live.is-reconnecting {
        background: var(--brand-secondary-subtle);
        border-color: rgba(205, 153, 51, 0.45);
        color: var(--text-accent);
    }
    .wa-live-dot {
        width: 8px;
        height: 8px;
        border-radius: 9999px;
        background: currentColor;
        display: inline-block;
        animation: waLivePulse 1.8s ease-in-out infinite;
    }
    @keyframes waLivePulse {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.4; transform: scale(0.82); }
    }
    .wa-live-toast {
        position: fixed;
        bottom: 22px;
        left: 22px;
        z-index: 60;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 16px;
        border-radius: 14px;
        background: var(--brand-primary);
        color: var(--brand-on-primary);
        border: 1px solid rgba(205, 153, 51, 0.45);
        box-shadow: var(--shadow-sm);
        font-size: 13px;
        font-weight: 700;
        animation: waToastIn 0.2s ease-out;
    }
    .wa-live-toast[hidden] {
        display: none;
    }
    @keyframes waToastIn {
        from { opacity: 0; transform: translateY(8px); }
        to { opacity: 1; transform: translateY(0); }
    }
</style>
