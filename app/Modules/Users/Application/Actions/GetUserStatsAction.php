<?php

namespace App\Modules\Users\Application\Actions;

use App\Modules\Users\Application\DTOs\UserStatsDTO;
use App\Modules\Users\Domain\Repositories\UserRepositoryInterface;

class GetUserStatsAction
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(): UserStatsDTO
    {
        return $this->userRepository->getStats();
    }
}
