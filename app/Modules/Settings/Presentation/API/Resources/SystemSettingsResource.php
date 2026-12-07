<?php

namespace App\Modules\Settings\Presentation\API\Resources;

use App\Modules\Settings\Application\DTOs\SystemSettingsDTO;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read SystemSettingsDTO $resource
 */
class SystemSettingsResource extends JsonResource
{
    /**
     * @return array{
     *     password_min_length: int,
     *     login_max_attempts: int,
     *     login_lockout_minutes: int
     * }
     */
    public function toArray(Request $request): array
    {
        return $this->resource->toArray();
    }
}
