<?php

namespace App\Modules\Home\Application\Actions;

use App\Modules\Home\Application\DTOs\HomeOverviewStatsDTO;
use App\Modules\Home\Domain\Repositories\HomeStatsRepositoryInterface;

/**
 * Retrieve system-wide overview counts for the Home dashboard.
 */
class GetHomeOverviewStatsAction
{
    public function __construct(
        private readonly HomeStatsRepositoryInterface $homeStatsRepository,
    ) {}

    public function execute(): HomeOverviewStatsDTO
    {
        return $this->homeStatsRepository->getOverviewStats();
    }
}
