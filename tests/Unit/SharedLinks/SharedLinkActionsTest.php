<?php

namespace Tests\Unit\SharedLinks;

use App\Models\Department;
use App\Models\File;
use App\Models\Folder;
use App\Models\SharedLink;
use App\Models\User;
use App\Modules\Archive\Domain\Contracts\ArchiveCloudStorageInterface;
use App\Modules\Archive\Domain\Exceptions\UnauthorizedDepartmentFolderAccessException;
use App\Modules\Archive\Domain\Repositories\FileRepositoryInterface;
use App\Modules\Archive\Domain\Repositories\FolderRepositoryInterface;
use App\Modules\SharedLinks\Application\Actions\CheckPublicShareLiveStateAction;
use App\Modules\SharedLinks\Application\Actions\CreateSharedLinkAction;
use App\Modules\SharedLinks\Application\Actions\GeneratePublicFileDownloadUrlAction;
use App\Modules\SharedLinks\Application\Actions\UpdateSharedLinkAction;
use App\Modules\SharedLinks\Application\DTOs\CreateSharedLinkDTO;
use App\Modules\SharedLinks\Application\DTOs\PublicShareFolderFilterDTO;
use App\Modules\SharedLinks\Application\DTOs\UpdateSharedLinkDTO;
use App\Modules\SharedLinks\Application\Services\SharedLinkScopeResolver;
use App\Modules\SharedLinks\Application\Services\SharePortalBrandingResolver;
use App\Modules\SharedLinks\Domain\Contracts\ShareTokenGeneratorInterface;
use App\Modules\SharedLinks\Domain\Enums\ShareResourceType;
use App\Modules\SharedLinks\Domain\Exceptions\PasswordProtectionDisabledException;
use App\Modules\SharedLinks\Domain\Exceptions\ProtectedShareTargetException;
use App\Modules\SharedLinks\Domain\Exceptions\ShareDownloadDisabledException;
use App\Modules\SharedLinks\Domain\Exceptions\ShareOutOfScopeException;
use App\Modules\SharedLinks\Domain\Repositories\SharedLinkRepositoryInterface;
use App\Modules\SharedLinks\Infrastructure\Security\CryptoShareTokenGenerator;
use App\Modules\SharedLinks\Infrastructure\Security\HmacShareUnlockTokenService;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\Settings\Contracts\SharingSettingsProviderInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class SharedLinkActionsTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    /**
     * @param  list<int>  $activeDepartmentIds
     */
    private function departmentMember(int $id, array $activeDepartmentIds): User
    {
        $user = new User;
        $user->exists = true;
        $user->forceFill(['id' => $id, 'name' => 'أحمد']);
        $user->setRelation('roles', collect());
        $user->setRelation('departments', collect(array_map(static function (int $deptId): Department {
            $dept = new Department;
            $dept->exists = true;
            $dept->forceFill(['id' => $deptId, 'name' => "قسم {$deptId}", 'is_active' => true]);

            return $dept;
        }, $activeDepartmentIds)));

        return $user;
    }

    public function test_crypto_token_generator_produces_unique_tokens_and_deterministic_sha256_hashes(): void
    {
        $generator = new CryptoShareTokenGenerator;
        $tokenA = $generator->generatePlainToken();
        $tokenB = $generator->generatePlainToken();

        $this->assertSame(64, strlen($tokenA));
        $this->assertNotSame($tokenA, $tokenB);
        $this->assertSame(64, strlen($generator->hashToken($tokenA)));
        $this->assertSame($generator->hashToken($tokenA), $generator->hashToken("  {$tokenA}  "));
        $this->assertNotSame($tokenA, $generator->hashToken($tokenA));
    }

    public function test_hmac_unlock_token_binds_to_uuid_and_password_hash_and_expiry(): void
    {
        $service = new HmacShareUnlockTokenService;
        $link = new SharedLink;
        $link->exists = true;
        $link->setRawAttributes([
            'id' => 1,
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'token_hash' => str_repeat('a', 64),
            'password_hash' => '$2y$12$abcdefghijklmnopqrstuvwxyz123456',
            'expires_at' => Carbon::now()->addHours(24)->toDateTimeString(),
        ]);

        $issued = $service->issue($link);
        $this->assertTrue($service->verify($link, $issued['token']));
        $this->assertFalse($service->verify($link, 'tampered.token'));

        // Changing password_hash immediately invalidates previously issued unlock tokens
        $link->setRawAttributes([
            ...$link->getAttributes(),
            'password_hash' => '$2y$12$differentpasswordhash99999999999',
        ]);
        $this->assertFalse($service->verify($link, $issued['token']));
    }

    public function test_create_shared_link_supports_flexible_durations_and_validates_password_policy_root_and_department_scope(): void
    {
        $root = new Folder;
        $root->exists = true;
        $root->setRawAttributes(['id' => 1, 'name' => 'wadi-alain-archive', 'parent_id' => null, 'department_id' => null]);

        $hrFolder = new Folder;
        $hrFolder->exists = true;
        $hrFolder->setRawAttributes(['id' => 5, 'name' => 'عقود الموظفين', 'parent_id' => 2, 'department_id' => 1]);

        $otherDeptFolder = new Folder;
        $otherDeptFolder->exists = true;
        $otherDeptFolder->setRawAttributes(['id' => 9, 'name' => 'مجلد المالية', 'parent_id' => 1, 'department_id' => 2]);

        $settings = Mockery::mock(SharingSettingsProviderInterface::class);
        $settings->shouldReceive('defaultDurationHours')->andReturn(24);
        $settings->shouldReceive('allowPasswordProtection')->andReturn(false);
        $settings->shouldReceive('allowDownloadByDefault')->andReturn(true);
        $settings->shouldReceive('frontendUrl')->andReturn('https://archive.institution.test');
        $settings->shouldReceive('publicPathPrefix')->andReturn('share');

        $folderRepo = Mockery::mock(FolderRepositoryInterface::class);
        $folderRepo->shouldReceive('findRootFolder')->andReturn($root);
        $folderRepo->shouldReceive('findById')->with(1)->andReturn($root);
        $folderRepo->shouldReceive('findById')->with(5)->andReturn($hrFolder);
        $folderRepo->shouldReceive('findById')->with(9)->andReturn($otherDeptFolder);

        $cloud = Mockery::mock(ArchiveCloudStorageInterface::class);
        $cloud->shouldReceive('rootFolder')->andReturn('wadi-alain-archive');

        $createdShare = new SharedLink;
        $createdShare->exists = true;
        $createdShare->setRawAttributes(['id' => 10, 'uuid' => '33333333-3333-3333-3333-333333333333']);

        $shareRepo = Mockery::mock(SharedLinkRepositoryInterface::class);
        $shareRepo->shouldReceive('create')
            ->once()
            ->with(Mockery::on(function (array $attrs): bool {
                $hours = (int) round(Carbon::now()->diffInHours(Carbon::parse($attrs['expires_at'])));

                return $hours >= 11 && $hours <= 12;
            }))
            ->andReturn($createdShare);

        $tokenGenerator = Mockery::mock(ShareTokenGeneratorInterface::class);
        $tokenGenerator->shouldReceive('generatePlainToken')->once()->andReturn(str_repeat('c', 64));
        $tokenGenerator->shouldReceive('hashToken')->once()->andReturn(str_repeat('d', 64));
        $tokenGenerator->shouldReceive('encryptToken')->once()->with(str_repeat('c', 64))->andReturn('encrypted-token');
        $tokenGenerator->shouldReceive('buildPublicUrl')->once()->with(str_repeat('c', 64))->andReturn('https://archive.institution.test/share/'.str_repeat('c', 64));

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')->once();

        $action = new CreateSharedLinkAction(
            sharedLinkRepository: $shareRepo,
            folderRepository: $folderRepo,
            fileRepository: Mockery::mock(FileRepositoryInterface::class),
            cloudStorage: $cloud,
            tokenGenerator: $tokenGenerator,
            settings: $settings,
            activityLogger: $logger,
        );

        $hrMember = $this->departmentMember(50, [1]);

        // Arbitrary duration (12 hours) is accepted when in actor's department
        $result = $action->execute(new CreateSharedLinkDTO(ShareResourceType::FOLDER, 5, durationHours: 12), $hrMember);
        $this->assertSame('https://archive.institution.test/share/'.str_repeat('c', 64), $result['share_url']);

        // Password rejected when disabled in settings
        try {
            $action->execute(new CreateSharedLinkDTO(ShareResourceType::FOLDER, 9, durationHours: 24, password: 'secret'), $hrMember);
            $this->fail('Expected PasswordProtectionDisabledException');
        } catch (PasswordProtectionDisabledException) {
            // Expected
        }

        // Root folder cannot be shared
        try {
            $action->execute(new CreateSharedLinkDTO(ShareResourceType::FOLDER, 1, durationHours: 24), $hrMember);
            $this->fail('Expected ProtectedShareTargetException');
        } catch (ProtectedShareTargetException) {
            // Expected
        }

        // Folder outside actor active department rejected
        $this->expectException(UnauthorizedDepartmentFolderAccessException::class);
        $action->execute(new CreateSharedLinkDTO(ShareResourceType::FOLDER, 9, durationHours: 24), $hrMember);
    }

    public function test_update_shared_link_prevents_disabling_both_view_and_download_and_supports_arbitrary_duration(): void
    {
        $link = new SharedLink;
        $link->exists = true;
        $link->setRawAttributes([
            'id' => 8,
            'uuid' => '44444444-4444-4444-4444-444444444444',
            'created_by' => 50,
            'department_id' => 1,
            'allow_view' => true,
            'allow_download' => false,
            'expires_at' => Carbon::now()->addHours(24)->toDateTimeString(),
            'revoked_at' => null,
        ]);

        $repo = Mockery::mock(SharedLinkRepositoryInterface::class);
        $repo->shouldReceive('findByUuid')->with($link->uuid)->andReturn($link);
        $repo->shouldReceive('update')
            ->once()
            ->with($link, Mockery::on(function (array $attrs): bool {
                $hours = (int) round(Carbon::now()->diffInHours(Carbon::parse($attrs['expires_at'])));

                return $hours >= 719 && $hours <= 720;
            }))
            ->andReturn($link);

        $settings = Mockery::mock(SharingSettingsProviderInterface::class);
        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')->once();

        $action = new UpdateSharedLinkAction($repo, $settings, $logger);

        try {
            $action->execute(new UpdateSharedLinkDTO(
                shareUuid: $link->uuid,
                allowView: false,
            ));
            $this->fail('Expected ShareOutOfScopeException when both allow_view and allow_download are disabled');
        } catch (ShareOutOfScopeException $e) {
            $this->assertSame('SHARE_VIEW_DISABLED', $e->errors()['code']);
        }

        $action->execute(new UpdateSharedLinkDTO(
            shareUuid: $link->uuid,
            durationHours: 720,
        ));
    }

    public function test_generate_public_download_url_uses_short_ttl_from_settings_and_enforces_allow_download(): void
    {
        $plainToken = str_repeat('b', 64);
        $tokenHash = hash('sha256', $plainToken);

        $link = new SharedLink;
        $link->exists = true;
        $link->setRawAttributes([
            'id' => 4,
            'uuid' => '22222222-2222-2222-2222-222222222222',
            'token_hash' => $tokenHash,
            'resource_type' => 'file',
            'resource_id' => 101,
            'allow_view' => true,
            'allow_download' => false,
            'expires_at' => Carbon::now()->addHours(24)->toDateTimeString(),
            'revoked_at' => null,
            'password_hash' => null,
            'download_count' => 0,
        ]);

        $file = new File;
        $file->exists = true;
        $file->setRawAttributes([
            'id' => 101,
            'original_name' => 'report.pdf',
            'storage_key' => 'wadi-alain-archive/عام/uuid.pdf',
            'status' => File::STATUS_UPLOADED,
            'size' => 1024,
        ]);

        $repo = Mockery::mock(SharedLinkRepositoryInterface::class);
        $repo->shouldReceive('findByTokenHash')->with($tokenHash)->andReturn($link);
        $repo->shouldReceive('findActiveFile')->with(101)->andReturn($file);
        $repo->shouldReceive('recordDownload')->once()->with($link);

        $tokenGenerator = Mockery::mock(ShareTokenGeneratorInterface::class);
        $tokenGenerator->shouldReceive('hashToken')->with($plainToken)->andReturn($tokenHash);

        $settings = Mockery::mock(SharingSettingsProviderInterface::class);
        $settings->shouldReceive('allowDownloadByDefault')->andReturn(true);
        $settings->shouldReceive('downloadUrlTtlMinutes')->once()->andReturn(10);

        $cloud = Mockery::mock(ArchiveCloudStorageInterface::class);
        $cloud->shouldReceive('isCloudConfigured')->once()->andReturn(true);
        $cloud->shouldReceive('existsOnCloud')->with('wadi-alain-archive/عام/uuid.pdf')->once()->andReturn(true);
        $cloud->shouldReceive('temporaryDownloadUrl')
            ->once()
            ->with('wadi-alain-archive/عام/uuid.pdf', 'report.pdf', 10)
            ->andReturn('https://s3.signed.example/report.pdf?X-Amz-Expires=600');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')->twice(); // 1 unauthorized attempt + 1 download event

        $resolver = new SharedLinkScopeResolver($repo, $tokenGenerator, new HmacShareUnlockTokenService, $logger);
        $action = new GeneratePublicFileDownloadUrlAction($resolver, $repo, $cloud, $settings, $logger);

        // Blocked when allow_download is false
        try {
            $action->execute($plainToken, 101);
            $this->fail('Expected ShareDownloadDisabledException');
        } catch (ShareDownloadDisabledException) {
            // Expected
        }

        // Allowed when allow_download is true, using exact 10-minute S3 TTL
        $link->forceFill(['allow_download' => true]);
        $result = $action->execute($plainToken, 101);

        $this->assertSame('https://s3.signed.example/report.pdf?X-Amz-Expires=600', $result['download_url']);
        $this->assertSame(10, $result['expires_in_minutes']);
        $this->assertSame(600, $result['expires_in_seconds']);
    }

    public function test_check_public_share_live_state_detects_changes_without_audit_log_spam(): void
    {
        $plainToken = str_repeat('d', 64);
        $tokenHash = hash('sha256', $plainToken);

        $link = new SharedLink;
        $link->exists = true;
        $link->setRawAttributes([
            'id' => 77,
            'uuid' => '22222222-3333-4444-5555-666666666666',
            'token_hash' => $tokenHash,
            'resource_type' => ShareResourceType::FOLDER->value,
            'resource_id' => 10,
            'title' => 'مشاركة مباشرة',
            'allow_view' => true,
            'allow_download' => true,
            'expires_at' => Carbon::now()->addHours(12)->toDateTimeString(),
            'revoked_at' => null,
            'password_hash' => null,
        ]);

        $folder = new Folder;
        $folder->exists = true;
        $folder->setRawAttributes(['id' => 10, 'name' => 'ملفات 2026', 'parent_id' => 1]);

        $fileOne = new File;
        $fileOne->exists = true;
        $fileOne->setRawAttributes([
            'id' => 50,
            'original_name' => 'a.pdf',
            'size' => 1024,
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
        ]);

        $fileTwo = new File;
        $fileTwo->exists = true;
        $fileTwo->setRawAttributes([
            'id' => 51,
            'original_name' => 'b.pdf',
            'size' => 2048,
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
        ]);

        $repo = Mockery::mock(SharedLinkRepositoryInterface::class);
        $repo->shouldReceive('findByTokenHash')->with($tokenHash)->andReturn($link);
        $repo->shouldReceive('findActiveFolder')->with(10)->andReturn($folder);
        $repo->shouldReceive('resolveScopedAncestorChain')->with($folder, 10)->andReturn([
            ['id' => 10, 'name' => 'ملفات 2026'],
        ]);
        $repo->shouldReceive('getActiveChildFolders')->with(10, null)->andReturn(collect());

        $paginatorOne = new LengthAwarePaginator([$fileOne], 1, 15, 1);
        $paginatorTwo = new LengthAwarePaginator([$fileOne, $fileTwo], 2, 15, 1);

        $repo->shouldReceive('paginateActiveFilesInFolder')
            ->times(2)
            ->with(10, Mockery::type(PublicShareFolderFilterDTO::class))
            ->andReturn($paginatorOne, $paginatorOne);
        $repo->shouldReceive('paginateActiveFilesInFolder')
            ->times(2)
            ->with(10, Mockery::type(PublicShareFolderFilterDTO::class))
            ->andReturn($paginatorTwo, $paginatorTwo);

        $tokenGenerator = Mockery::mock(ShareTokenGeneratorInterface::class);
        $tokenGenerator->shouldReceive('hashToken')->with($plainToken)->andReturn($tokenHash);

        $settings = Mockery::mock(SharingSettingsProviderInterface::class);
        $settings->shouldReceive('allowDownloadByDefault')->andReturn(true);
        $settings->shouldReceive('organizationName')->andReturn('مؤسسة وادي العين للتنمية الاجتماعية');
        $settings->shouldReceive('organizationLogoUrl')->andReturn('/images/organization-logo.jpg');
        $settings->shouldReceive('sharePortalTitle')->andReturn('بوابة مشاركة الملفات الآمنة');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $resolver = new SharedLinkScopeResolver($repo, $tokenGenerator, new HmacShareUnlockTokenService, $logger);
        $branding = new SharePortalBrandingResolver($settings);
        $action = new CheckPublicShareLiveStateAction($resolver, $repo, $branding, $settings);

        // 1. Initial state + unchanged heartbeat
        $initial = $action->execute($plainToken);
        $this->assertSame('active', $initial['status']);
        $this->assertFalse($initial['changed']);

        $same = $action->execute($plainToken, null, null, null, $initial['version']);
        $this->assertFalse($same['changed']);
        $this->assertSame($initial['version'], $same['version']);

        // 2. New file added -> version changes immediately
        $afterFileAdded = $action->execute($plainToken, null, null, null, $initial['version']);
        $this->assertTrue($afterFileAdded['changed']);
        $this->assertSame('active', $afterFileAdded['status']);
        $this->assertNotSame($initial['version'], $afterFileAdded['version']);

        // 3. Download disabled -> version changes immediately
        $link->forceFill(['allow_download' => false]);
        $afterPermChange = $action->execute($plainToken, null, null, null, $afterFileAdded['version']);
        $this->assertTrue($afterPermChange['changed']);
        $this->assertFalse($afterPermChange['allow_download']);

        // 4. Link expires -> returns error status without writing audit log spam
        $link->setRawAttributes(array_merge($link->getAttributes(), [
            'expires_at' => Carbon::now()->subMinute()->toDateTimeString(),
        ]));
        $afterExpiry = $action->execute($plainToken, null, null, null, $afterPermChange['version']);
        $this->assertTrue($afterExpiry['changed']);
        $this->assertSame('error', $afterExpiry['status']);
        $this->assertSame('SHARED_LINK_EXPIRED', $afterExpiry['error_code']);
    }
}
