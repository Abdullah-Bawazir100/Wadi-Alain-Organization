<?php

namespace App\Modules\Settings\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Settings\Application\Actions\GetSystemSettingsAction;
use App\Modules\Settings\Application\Actions\UpdateSystemSettingsAction;
use App\Modules\Settings\Application\DTOs\UpdateSystemSettingsDTO;
use App\Modules\Settings\Presentation\API\Requests\UpdateSystemSettingsRequest;
use App\Modules\Settings\Presentation\API\Resources\SystemSettingsResource;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class SettingsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly GetSystemSettingsAction $getSystemSettingsAction,
        private readonly UpdateSystemSettingsAction $updateSystemSettingsAction,
    ) {}

    public function show(): JsonResponse
    {
        $settings = $this->getSystemSettingsAction->execute();

        return $this->success(
            data: new SystemSettingsResource($settings),
            message: 'تم جلب إعدادات النظام بنجاح.',
            statusCode: 200
        );
    }

    public function update(UpdateSystemSettingsRequest $request): JsonResponse
    {
        /** @var User|null $actor */
        $actor = $request->user();

        $dto = UpdateSystemSettingsDTO::fromArray($request->validated());
        $settings = $this->updateSystemSettingsAction->execute($dto, $actor);

        return $this->success(
            data: new SystemSettingsResource($settings),
            message: 'تم تحديث إعدادات النظام بنجاح.',
            statusCode: 200
        );
    }
}
