<?php

namespace App\Modules\SharedLinks\Application\Services;

use App\Shared\Settings\Contracts\SharingSettingsProviderInterface;

class SharePortalBrandingResolver
{
    public function __construct(
        private readonly SharingSettingsProviderInterface $settings,
    ) {}

    /**
     * @return array{
     *     name: string,
     *     name_en: string,
     *     logo_url: ?string,
     *     portal_title: string,
     *     portal_title_en: string,
     *     colors: array{primary: string, secondary: string}
     * }
     */
    public function branding(): array
    {
        $rawLogo = $this->settings->organizationLogoUrl() ?? '/images/organization-logo.jpg';
        $logoUrl = $this->resolveLogoUrl($rawLogo);

        $colors = (function_exists('app') && app()->bound('config'))
            ? (array) config('sharing.brand_colors', [])
            : [];

        $nameEn = function_exists('app') && app()->bound('config')
            ? trim((string) config('sharing.organization_name_en', 'WADI AL AIN SOCIAL DEVELOPMENT ORG. (WASDO)'))
            : 'WADI AL AIN SOCIAL DEVELOPMENT ORG. (WASDO)';

        $portalTitleEn = function_exists('app') && app()->bound('config')
            ? trim((string) config('sharing.portal_title_en', 'Secure File Sharing Portal'))
            : 'Secure File Sharing Portal';

        return [
            'name' => $this->settings->organizationName(),
            'name_en' => $nameEn !== '' ? $nameEn : 'WADI AL AIN SOCIAL DEVELOPMENT ORG. (WASDO)',
            'logo_url' => $logoUrl,
            'portal_title' => $this->settings->sharePortalTitle(),
            'portal_title_en' => $portalTitleEn !== '' ? $portalTitleEn : 'Secure File Sharing Portal',
            'colors' => [
                'primary' => (string) ($colors['primary'] ?? '#020066'),
                'secondary' => (string) ($colors['secondary'] ?? '#cd9933'),
            ],
        ];
    }

    private function resolveLogoUrl(?string $rawLogo): ?string
    {
        if ($rawLogo === null || trim($rawLogo) === '') {
            return null;
        }

        $trimmed = trim($rawLogo);

        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            return $trimmed;
        }

        if (function_exists('app') && app()->bound('url') && function_exists('asset')) {
            return asset(ltrim($trimmed, '/'));
        }

        return $trimmed;
    }

    public function resolveFileCategory(?string $extension, ?string $mimeType): string
    {
        $ext = strtolower(ltrim(trim((string) $extension), '.'));
        $mime = strtolower(trim((string) $mimeType));

        if ($ext === 'pdf' || $mime === 'application/pdf') {
            return 'pdf';
        }

        if (
            in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp', 'ico'], true)
            || str_starts_with($mime, 'image/')
        ) {
            return 'image';
        }

        if (
            in_array($ext, ['mp4', 'mov', 'avi', 'mkv', 'webm', 'wmv', 'm4v'], true)
            || str_starts_with($mime, 'video/')
        ) {
            return 'video';
        }

        if (
            in_array($ext, ['mp3', 'wav', 'ogg', 'm4a', 'aac', 'flac'], true)
            || str_starts_with($mime, 'audio/')
        ) {
            return 'audio';
        }

        if (
            in_array($ext, ['xls', 'xlsx', 'csv', 'ods'], true)
            || str_contains($mime, 'spreadsheet')
            || str_contains($mime, 'excel')
        ) {
            return 'spreadsheet';
        }

        if (
            in_array($ext, ['ppt', 'pptx', 'odp'], true)
            || str_contains($mime, 'presentation')
            || str_contains($mime, 'powerpoint')
        ) {
            return 'presentation';
        }

        if (
            in_array($ext, ['doc', 'docx', 'odt', 'rtf', 'txt', 'md'], true)
            || str_contains($mime, 'wordprocessing')
            || str_contains($mime, 'msword')
            || str_starts_with($mime, 'text/')
        ) {
            return 'document';
        }

        if (in_array($ext, ['zip', 'rar', '7z', 'tar', 'gz'], true)) {
            return 'archive';
        }

        return 'file';
    }

    public function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return "{$bytes} B";
        }

        if ($bytes < 1048576) {
            return round($bytes / 1024, 2).' KB';
        }

        if ($bytes < 1073741824) {
            return round($bytes / 1048576, 2).' MB';
        }

        return round($bytes / 1073741824, 2).' GB';
    }
}
