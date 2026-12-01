<?php

namespace Tests\Unit\Users;

use App\Models\User;
use App\Modules\Users\Application\Actions\CreateUserAction;
use App\Modules\Users\Application\DTOs\CreateUserDTO;
use App\Modules\Users\Application\Services\DefaultPasswordGenerator;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\Storage\Contracts\FileStorageInterface;
use Illuminate\Http\UploadedFile;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class CreateUserActionTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_create_user_action_generates_default_password_and_creates_user_without_image(): void
    {
        $dto = CreateUserDTO::fromArray([
            'name' => 'خالد صالح',
            'phone' => '770001122',
            'department_ids' => [2, 4],
        ]);

        $user = new User([
            'name' => 'خالد صالح',
            'phone' => '770001122',
            'user_name' => '770001122',
            'must_change_password' => true,
        ]);

        $generator = Mockery::mock(DefaultPasswordGenerator::class);
        $generator->shouldReceive('generate')->once()->andReturn('Ab12Cd34Ef');

        $fileStorage = Mockery::mock(FileStorageInterface::class);
        $fileStorage->shouldNotReceive('store');

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('create')
            ->once()
            ->with($dto->toArray('Ab12Cd34Ef'), [2, 4], [])
            ->andReturn($user);

        $action = new CreateUserAction($repository, $generator, $fileStorage);
        $result = $action->execute($dto);

        $this->assertSame($user, $result->user);
        $this->assertSame('Ab12Cd34Ef', $result->temporaryPassword);
    }

    public function test_create_user_action_cleans_up_stored_image_if_repository_throws(): void
    {
        $image = UploadedFile::fake()->image('avatar.png');
        $dto = CreateUserDTO::fromArray([
            'name' => 'خالد صالح',
            'phone' => '770001122',
            'image' => $image,
        ]);

        $generator = Mockery::mock(DefaultPasswordGenerator::class);
        $generator->shouldReceive('generate')->once()->andReturn('Ab12Cd34Ef');

        $fileStorage = Mockery::mock(FileStorageInterface::class);
        $fileStorage->shouldReceive('store')->once()->with($image, 'users/images')->andReturn('users/images/uuid.png');
        $fileStorage->shouldReceive('delete')->once()->with('users/images/uuid.png')->andReturn(true);

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('create')->once()->andThrow(new RuntimeException('DB error'));

        $action = new CreateUserAction($repository, $generator, $fileStorage);

        $this->expectException(RuntimeException::class);
        $action->execute($dto);
    }
}
