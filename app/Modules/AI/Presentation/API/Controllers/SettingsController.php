<?php

namespace App\Modules\AI\Presentation\API\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AI\Application\Services\ProviderManager;
use App\Shared\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;

class SettingsController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly ProviderManager $providerManager,
    ) {}

    public function show(): JsonResponse
    {
        return $this->success(
            data: $this->providerManager->settingsSummary(),
            message: 'تم جلب إعدادات المساعد الذكي بنجاح.',
            statusCode: 200,
        );
    }
}
