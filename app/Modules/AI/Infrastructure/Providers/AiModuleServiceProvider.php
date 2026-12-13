<?php

namespace App\Modules\AI\Infrastructure\Providers;

use App\Modules\AI\Domain\Contracts\ConversationRepositoryInterface;
use App\Modules\AI\Infrastructure\Repositories\ConversationRepositoryImplementation;
use Illuminate\Support\ServiceProvider;

class AiModuleServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            ConversationRepositoryInterface::class,
            ConversationRepositoryImplementation::class,
        );
    }

    public function boot(): void
    {
        //
    }
}
