@php
    $nameEn = $org['name_en'] ?? config('sharing.organization_name_en', 'WADI AL AIN SOCIAL DEVELOPMENT ORG. (WASDO)');
    $portalTitleEn = $org['portal_title_en'] ?? config('sharing.portal_title_en', 'Secure File Sharing Portal');
@endphp
<header class="wa-header">
    <div class="wa-header-inner">
        {{-- Right Side (Arabic Brand + Logo) --}}
        <div class="wa-brand wa-brand-ar">
            <div class="wa-logo-tile">
                @if (! empty($org['logo_url']))
                    <img src="{{ $org['logo_url'] }}" alt="{{ $org['name'] }}">
                @else
                    <svg width="30" height="30" viewBox="0 0 36 36" fill="none" aria-hidden="true">
                        <path d="M18 3L5 8.5V17.5C5 25.4 10.5 31.8 18 33.5C25.5 31.8 31 25.4 31 17.5V8.5L18 3Z" fill="#020066"/>
                        <path d="M11 14C11 12.9 11.9 12 13 12H16.5L18.2 14H23C24.1 14 25 14.9 25 16V23C25 24.1 24.1 25 23 25H13C11.9 25 11 24.1 11 23V14Z" fill="#cd9933"/>
                    </svg>
                @endif
            </div>
            <div class="wa-brand-text">
                <h1 class="wa-brand-title">{{ $org['name'] }}</h1>
                <p class="wa-brand-subtitle">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    </svg>
                    {{ $org['portal_title'] }}
                </p>
            </div>
        </div>

        {{-- Center (Link Permissions, Expiry & Theme Toggle) --}}
        <div class="wa-header-actions">
            {{ $slot ?? '' }}

            <button
                type="button"
                class="wa-theme-btn"
                onclick="window.toggleWadiTheme && window.toggleWadiTheme()"
                title="تبديل المظهر الفاتح / الداكن"
                aria-label="تبديل المظهر"
            >
                <svg class="wa-icon-sun" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <circle cx="12" cy="12" r="4"/>
                    <path d="M12 2v2"/><path d="M12 20v2"/>
                    <path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/>
                    <path d="M2 12h2"/><path d="M20 12h2"/>
                    <path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>
                </svg>
                <svg class="wa-icon-moon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>
                </svg>
            </button>
        </div>

        {{-- Left Side (English Brand + Logo mirroring Arabic layout) --}}
        <div class="wa-brand wa-brand-en" dir="ltr">
            <div class="wa-logo-tile">
                @if (! empty($org['logo_url']))
                    <img src="{{ $org['logo_url'] }}" alt="{{ $nameEn }}">
                @else
                    <svg width="30" height="30" viewBox="0 0 36 36" fill="none" aria-hidden="true">
                        <path d="M18 3L5 8.5V17.5C5 25.4 10.5 31.8 18 33.5C25.5 31.8 31 25.4 31 17.5V8.5L18 3Z" fill="#020066"/>
                        <path d="M11 14C11 12.9 11.9 12 13 12H16.5L18.2 14H23C24.1 14 25 14.9 25 16V23C25 24.1 24.1 25 23 25H13C11.9 25 11 24.1 11 23V14Z" fill="#cd9933"/>
                    </svg>
                @endif
            </div>
            <div class="wa-brand-text">
                <span class="wa-brand-title wa-brand-title-en">{{ $nameEn }}</span>
                <p class="wa-brand-subtitle">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    </svg>
                    {{ $portalTitleEn }}
                </p>
            </div>
        </div>
    </div>
</header>
