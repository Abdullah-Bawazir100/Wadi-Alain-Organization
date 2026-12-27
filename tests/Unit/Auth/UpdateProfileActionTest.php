<?php

namespace Tests\Unit\Auth;

use App\Models\User;
use App\Modules\Auth\Application\Actions\UpdateProfileAction;
use App\Modules\Auth\Application\DTOs\UpdateProfileDTO;
use App\Modules\Auth\Domain\Repositories\AuthRepositoryInterface;
use App\Shared\ActivityLog\Contracts\ActivityLoggerInterface;
use App\Shared\ActivityLog\DTOs\RecordActivityDTO;
use App\Shared\Storage\Contracts\FileStorageInterface;
use Illuminate\Http\UploadedFile;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class UpdateProfileActionTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_returns_user_without_writing_or_logging_when_dto_is_empty(): void
    {
        $user = new User;
        $user->forceFill(['id' => 7, 'name' => 'أحمد']);
        $user->setRelation('departments', collect());
        $user->setRelation('roles', collect());
        $user->setRelation('permissions', collect());

        $repo = Mockery::mock(AuthRepositoryInterface::class);
        $repo->shouldNotReceive('updateProfile');

        $storage = Mockery::mock(FileStorageInterface::class);
        $storage->shouldNotReceive('store');
        $storage->shouldNotReceive('delete');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $result = (new UpdateProfileAction($repo, $storage, $logger))
            ->execute($user, UpdateProfileDTO::fromArray([], '127.0.0.1'));

        $this->assertSame($user, $result);
    }

    public function test_updates_profile_replaces_image_deletes_old_image_and_records_activity(): void
    {
        $user = new User;
        $user->exists = true;
        $user->forceFill([
            'id' => 10,
            'name' => 'سالم قديم',
            'image' => 'users/images/old.png',
        ]);

        $updated = clone $user;
        $updated->forceFill([
            'name' => 'سالم جديد',
            'email' => 'salem@gmail.com',
            'image' => 'users/images/new.png',
        ]);

        $file = UploadedFile::fake()->image('avatar.png', 200, 200);

        $repo = Mockery::mock(AuthRepositoryInterface::class);
        $repo->shouldReceive('updateProfile')
            ->once()
            ->with($user, [
                'name' => 'سالم جديد',
                'email' => 'salem@gmail.com',
                'image' => 'users/images/new.png',
            ])
            ->andReturn($updated);

        $storage = Mockery::mock(FileStorageInterface::class);
        $storage->shouldReceive('store')->once()->with($file, 'users/images')->andReturn('users/images/new.png');
        $storage->shouldReceive('delete')->once()->with('users/images/old.png');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldReceive('record')
            ->once()
            ->with(Mockery::on(static fn (RecordActivityDTO $dto): bool => $dto->logName === 'auth'
                && $dto->event === 'updated'
                && $dto->properties['source'] === 'profile'));

        $result = (new UpdateProfileAction($repo, $storage, $logger))
            ->execute($user, UpdateProfileDTO::fromArray([
                'name' => '  سالم جديد  ',
                'email' => '  Salem@Gmail.com ',
                'image' => $file,
                'role_ids' => [1],
                'is_active' => false,
            ], '10.0.0.1'));

        $this->assertSame('users/images/new.png', $result->image);
    }

    public function test_deletes_newly_stored_image_when_repository_update_fails(): void
    {
        $user = new User;
        $user->exists = true;
        $user->forceFill(['id' => 11, 'name' => 'خالد', 'image' => 'users/images/old.png']);

        $file = UploadedFile::fake()->image('avatar.png', 200, 200);

        $repo = Mockery::mock(AuthRepositoryInterface::class);
        $repo->shouldReceive('updateProfile')->once()->andThrow(new RuntimeException('DB error'));

        $storage = Mockery::mock(FileStorageInterface::class);
        $storage->shouldReceive('store')->once()->with($file, 'users/images')->andReturn('users/images/new.png');
        $storage->shouldReceive('delete')->once()->with('users/images/new.png');

        $logger = Mockery::mock(ActivityLoggerInterface::class);
        $logger->shouldNotReceive('record');

        $this->expectException(RuntimeException::class);

        (new UpdateProfileAction($repo, $storage, $logger))
            ->execute($user, UpdateProfileDTO::fromArray(['image' => $file]));
    }
}
