<?php

namespace Tests\Unit\Users;

use App\Models\User;
use App\Modules\Users\Application\Actions\CreateUserAction;
use App\Modules\Users\Application\DTOs\CreateUserDTO;
use App\Modules\Users\Application\Services\DefaultPasswordGenerator;
use App\Modules\Users\Domain\Contracts\UserCredentialsDispatcherInterface;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use App\Shared\Mail\DTOs\UserCredentialsEmailDTO;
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

        $dispatcher = Mockery::mock(UserCredentialsDispatcherInterface::class);
        $dispatcher->shouldNotReceive('dispatch');

        $action = new CreateUserAction($repository, $generator, $fileStorage, $dispatcher);
        $result = $action->execute($dto);

        $this->assertSame($user, $result->user);
        $this->assertSame('Ab12Cd34Ef', $result->temporaryPassword);
        $this->assertFalse($result->credentialsEmailQueued);
    }

    public function test_create_user_action_dispatches_credentials_email_when_user_has_email(): void
    {
        $dto = CreateUserDTO::fromArray([
            'name' => 'سارة أحمد',
            'phone' => '771112233',
            'user_name' => 'sara_ahmed',
            'email' => 'sara@example.com',
        ]);

        $user = new User([
            'name' => 'سارة أحمد',
            'phone' => '771112233',
            'user_name' => 'sara_ahmed',
            'email' => 'sara@example.com',
            'must_change_password' => true,
        ]);

        $generator = Mockery::mock(DefaultPasswordGenerator::class);
        $generator->shouldReceive('generate')->once()->andReturn('xy12zz');

        $fileStorage = Mockery::mock(FileStorageInterface::class);
        $fileStorage->shouldNotReceive('store');

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('create')
            ->once()
            ->with($dto->toArray('xy12zz'), [], [])
            ->andReturn($user);

        $dispatcher = Mockery::mock(UserCredentialsDispatcherInterface::class);
        $dispatcher->shouldReceive('dispatch')
            ->once()
            ->with(Mockery::on(static fn (UserCredentialsEmailDTO $mail): bool => $mail->recipientEmail === 'sara@example.com'
                && $mail->recipientName === 'سارة أحمد'
                && $mail->userName === 'sara_ahmed'
                && $mail->temporaryPassword === 'xy12zz'
                && $mail->mustChangePassword === true));

        $action = new CreateUserAction($repository, $generator, $fileStorage, $dispatcher);
        $result = $action->execute($dto);

        $this->assertTrue($result->credentialsEmailQueued);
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

        $dispatcher = Mockery::mock(UserCredentialsDispatcherInterface::class);
        $dispatcher->shouldNotReceive('dispatch');

        $action = new CreateUserAction($repository, $generator, $fileStorage, $dispatcher);

        $this->expectException(RuntimeException::class);
        $action->execute($dto);
    }
}
