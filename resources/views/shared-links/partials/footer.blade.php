<footer class="wa-footer">
    <div class="wa-footer-inner">
        <span>&copy; {{ date('Y') }} {{ $org['name'] }} — جميع الحقوق محفوظة.</span>
        <span>نظام الأرشفة وإدارة المشروعات الرقمي · بوابة مشاركة آمنة</span>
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
