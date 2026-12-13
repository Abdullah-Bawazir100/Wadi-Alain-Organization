<?php

namespace App\Modules\RecycleBin\Application\Actions;

use App\Models\User;
use App\Modules\RecycleBin\Application\DTOs\RecycleBinStatsDTO;
use App\Modules\RecycleBin\Domain\Repositories\RecycleBinRepositoryInterface;
use App\Modules\RecycleBin\Domain\Services\RecycleBinAccessGuard;

class GetRecycleBinStatsAction
{
    public function __construct(
        private readonly RecycleBinRepositoryInterface $recycleBinRepository,
        private readonly RecycleBinAccessGuard $accessGuard = new RecycleBinAccessGuard,
    ) {}

    public function execute(?User $actor = null, ?int $departmentId = null): RecycleBinStatsDTO
    {
        return $this->recycleBinRepository->getStats(
            accessibleDepartmentIds: $this->accessGuard->accessibleDepartmentIds($actor),
            departmentId: $departmentId,
        );
    }
}
