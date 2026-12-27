<?php

namespace Tests\Unit\Security;

use App\Models\User;
use App\Modules\Archive\Infrastructure\Storage\S3ArchiveCloudStorage;
use App\Modules\Archive\Presentation\API\Requests\ArchiveFileUploadValidation;
use App\Modules\Identity\Domain\Exceptions\PermissionEscalationException;
use App\Modules\Identity\Domain\Services\PermissionEscalationGuard;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductionSecurityGuardsTest extends TestCase
{
    public function test_archive_upload_allowlist_blocks_xss_and_executable_extensions(): void
    {
        foreach (['html', 'htm', 'xhtml', 'svg', 'xml', 'js', 'mjs', 'php', 'phtml', 'phar', 'exe', 'sh', 'ps1', 'jar'] as $ext) {
            $this->assertTrue(ArchiveFileUploadValidation::isBlockedExtension($ext), "Expected .{$ext} to be blocked.");
            $this->assertFalse(ArchiveFileUploadValidation::isAllowedExtension($ext), "Expected .{$ext} to be disallowed.");
        }

        foreach (['pdf', 'docx', 'xlsx', 'pptx', 'jpg', 'jpeg', 'png', 'webp', 'mp4', 'zip', 'txt', 'csv'] as $ext) {
            $this->assertFalse(ArchiveFileUploadValidation::isBlockedExtension($ext), "Expected .{$ext} to be allowed.");
            $this->assertTrue(ArchiveFileUploadValidation::isAllowedExtension($ext), "Expected .{$ext} to be allowed.");
        }
    }

    public function test_permission_escalation_guard_blocks_wildcard_unowned_permissions_and_own_role(): void
    {
        $guard = new PermissionEscalationGuard;

        $actor = new User;
        $actor->exists = true;
        $actor->forceFill(['id' => 10]);

        $ownPerm = new Permission;
        $ownPerm->forceFill(['name' => 'roles.view', 'guard_name' => 'sanctum']);

        $ownRole = new Role;
        $ownRole->forceFill(['id' => 5, 'name' => 'editor', 'guard_name' => 'sanctum']);
        $ownRole->setRelation('permissions', collect([$ownPerm]));

        $otherRole = new Role;
        $otherRole->forceFill(['id' => 6, 'name' => 'finance_mgr', 'guard_name' => 'sanctum']);
        $highPerm = new Permission;
        $highPerm->forceFill(['name' => 'users.delete', 'guard_name' => 'sanctum']);
        $otherRole->setRelation('permissions', collect([$highPerm]));

        $actor->setRelation('roles', collect([$ownRole]));
        $actor->setRelation('permissions', collect([$ownPerm]));

        // Granting own permission passes
        $guard->assertCanGrantPermissions($actor, ['roles.view']);

        // Wildcard rejected
        try {
            $guard->assertCanGrantPermissions($actor, ['*']);
            $this->fail('Expected PermissionEscalationException for wildcard.');
        } catch (PermissionEscalationException $e) {
            $this->assertSame(403, $e->getCode());
        }

        // Unowned permission rejected
        try {
            $guard->assertCanGrantPermissions($actor, ['users.delete']);
            $this->fail('Expected PermissionEscalationException for unowned permission.');
        } catch (PermissionEscalationException $e) {
            $this->assertSame(403, $e->getCode());
        }

        // Modifying own role rejected
        try {
            $guard->assertCanModifyRole($actor, $ownRole);
            $this->fail('Expected PermissionEscalationException for own role.');
        } catch (PermissionEscalationException $e) {
            $this->assertSame(403, $e->getCode());
        }

        // Modifying role with unowned permission rejected
        try {
            $guard->assertCanModifyRole($actor, $otherRole);
            $this->fail('Expected PermissionEscalationException for role with higher permissions.');
        } catch (PermissionEscalationException $e) {
            $this->assertSame(403, $e->getCode());
        }
    }

    public function test_temporary_view_url_forces_attachment_for_unsafe_mimes(): void
    {
        $capturedOptions = [];
        $fakeDisk = \Mockery::mock(FilesystemAdapter::class);
        $fakeDisk->shouldReceive('temporaryUrl')
            ->twice()
            ->andReturnUsing(static function (string $key, mixed $expiry, array $options) use (&$capturedOptions): string {
                $capturedOptions[] = $options;

                return "https://s3.test/{$key}";
            });

        Storage::shouldReceive('disk')->andReturn($fakeDisk);

        $storage = new S3ArchiveCloudStorage;
        $storage->temporaryViewUrl('doc.pdf', 'application/pdf');
        $storage->temporaryViewUrl('evil.html', 'text/html');

        $this->assertSame('inline', $capturedOptions[0]['ResponseContentDisposition']);
        $this->assertSame('application/pdf', $capturedOptions[0]['ResponseContentType']);

        $this->assertSame('attachment', $capturedOptions[1]['ResponseContentDisposition']);
        $this->assertSame('application/octet-stream', $capturedOptions[1]['ResponseContentType']);
    }
}
