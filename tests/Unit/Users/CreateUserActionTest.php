<?php

namespace Tests\Unit\Users;

use App\Models\User;
use App\Modules\Users\Application\Actions\CreateUserAction;
use App\Modules\Users\Application\DTOs\CreateUserDTO;
use App\Modules\Users\Application\Services\DefaultPasswordGenerator;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;

class CreateUserActionTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    public function test_create_user_action_generates_default_password_and_creates_user(): void
    {
        $dto = CreateUserDTO::fromArray([
            'name' => 'خالد صالح',
            'phone' => '770001122',
            'department_id' => 2,
        ]);

        $user = new User([
            'name' => 'خالد صالح',
            'phone' => '770001122',
            'user_name' => '770001122',
            'department_id' => 2,
            'must_change_password' => true,
        ]);

        $generator = Mockery::mock(DefaultPasswordGenerator::class);
        $generator->shouldReceive('generate')->once()->andReturn('Ab12Cd34Ef');

        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('create')
            ->once()
            ->with($dto->toArray('Ab12Cd34Ef'))
            ->andReturn($user);

        $action = new CreateUserAction($repository, $generator);
        $result = $action->execute($dto);

        $this->assertSame($user, $result->user);
        $this->assertSame('Ab12Cd34Ef', $result->temporaryPassword);
    }
}
