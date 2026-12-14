<?php

namespace App\Modules\Home\Domain\Repositories;

use App\Modules\Home\Application\DTOs\HomeOverviewStatsDTO;

/**
 * Contract for reading system-wide overview metrics for the Home dashboard.
 */
interface HomeStatsRepositoryInterface
{
    public function getOverviewStats(): HomeOverviewStatsDTO;
}
