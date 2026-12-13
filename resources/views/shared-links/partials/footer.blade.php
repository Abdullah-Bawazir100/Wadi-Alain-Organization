@php
    $nameEn = $org['name_en'] ?? config('sharing.organization_name_en', 'WADI AL AIN SOCIAL DEVELOPMENT ORG. (WASDO)');
    $portalTitleEn = $org['portal_title_en'] ?? config('sharing.portal_title_en', 'Secure File Sharing Portal');
@endphp
<footer class="wa-footer">
    <div class="wa-footer-inner">
        <div class="wa-footer-col">
            <span class="wa-footer-title">&copy; {{ date('Y') }} {{ $org['name'] }} — جميع الحقوق محفوظة.</span>
            <span class="wa-footer-sub">{{ $org['portal_title'] }} &middot; نظام الأرشفة وإدارة المشروعات الرقمي</span>
        </div>
        <div class="wa-footer-col wa-footer-en" dir="ltr">
            <span class="wa-footer-title">&copy; {{ date('Y') }} {{ $nameEn }} — All Rights Reserved.</span>
            <span class="wa-footer-sub">{{ $portalTitleEn }} &middot; Digital Archive &amp; Development System</span>
        </div>
    </div>
</footer>
<script>
    window.toggleWadiTheme = function () {
        var root = document.documentElement;
        var nextDark = !root.classList.contains('dark');
        if (nextDark) {
            root.classList.add('dark');
        } else {
            root.classList.remove('dark');
        }
        try {
            localStorage.setItem('wadi-alain-theme', nextDark ? 'dark' : 'light');
        } catch (e) {}
    };
</script>
