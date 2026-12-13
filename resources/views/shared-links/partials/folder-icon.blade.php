@php
    $sizePx = $sizePx ?? 56;
    $gradSuffix = $gradKey ?? '0';
    $hasContents = (bool) ($hasContents ?? false);
@endphp
<div style="position: relative; display: inline-flex; align-items: center; justify-content: center; width: {{ $sizePx }}px; height: {{ $sizePx }}px; flex-shrink: 0;">
    <svg viewBox="0 0 64 56" fill="none" xmlns="http://www.w3.org/2000/svg" style="width: 100%; height: 100%; filter: drop-shadow(0 2px 4px rgba(0, 0, 0, 0.12));" aria-hidden="true">
        <defs>
            <linearGradient id="waFolderBack{{ $gradSuffix }}" x1="4" y1="4" x2="58" y2="46" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="#E69F00"/>
                <stop offset="100%" stop-color="#C98200"/>
            </linearGradient>
            <linearGradient id="waFolderFront{{ $gradSuffix }}" x1="4" y1="14" x2="60" y2="52" gradientUnits="userSpaceOnUse">
                <stop offset="0%" stop-color="#FFE074"/>
                <stop offset="55%" stop-color="#FFC83D"/>
                <stop offset="100%" stop-color="#F3AE15"/>
            </linearGradient>
        </defs>
        <path d="M4 11C4 7.68629 6.68629 5 10 5H23.2C24.95 5 26.6 5.82 27.66 7.21L30.2 10.5H54C57.3137 10.5 60 13.1863 60 16.5V45C60 48.3137 57.3137 51 54 51H10C6.68629 51 4 48.3137 4 45V11Z" fill="url(#waFolderBack{{ $gradSuffix }})"/>
        @if ($hasContents)
            <rect x="10" y="12.5" width="44" height="14" rx="3" fill="#FFFDF7" fill-opacity="0.92"/>
        @endif
        <path d="M4 19.5C4 16.7386 6.23858 14.5 9 14.5H24.6C26.15 14.5 27.63 15.18 28.65 16.36L30.4 18.4C31.12 19.23 32.16 19.7 33.25 19.7H55C57.7614 19.7 60 21.9386 60 24.7V45.5C60 48.5376 57.5376 51 54.5 51H9.5C6.46243 51 4 48.5376 4 45.5V19.5Z" fill="url(#waFolderFront{{ $gradSuffix }})"/>
        <path d="M9 15.2H24.5C25.8 15.2 27.05 15.78 27.9 16.76L29.65 18.8C30.5 19.78 31.74 20.35 33.05 20.35H55C57.1 20.35 58.9 21.8 59.35 23.8" stroke="#FFF7D6" stroke-opacity="0.7" stroke-width="1.2" stroke-linecap="round"/>
        <path d="M6 47.5C6.8 49.4 8.6 50.6 10.7 50.6H53.3C55.4 50.6 57.2 49.4 58 47.5" stroke="#B57500" stroke-opacity="0.35" stroke-width="1.4" stroke-linecap="round"/>
    </svg>
</div>
