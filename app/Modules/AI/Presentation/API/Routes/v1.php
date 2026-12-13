<?php

use App\Modules\AI\Presentation\API\Controllers\ChatController;
use App\Modules\AI\Presentation\API\Controllers\ConversationController;
use App\Modules\AI\Presentation\API\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('agent')
    ->middleware(['auth:sanctum', 'user.active', 'password.changed'])
    ->group(function (): void {
        Route::post('chat', [ChatController::class, 'chat'])
            ->name('agent.chat')
            ->middleware('throttle:ai-chat');

        Route::post('chat/stream', [ChatController::class, 'stream'])
            ->name('agent.chat.stream')
            ->middleware('throttle:ai-chat');

        Route::get('conversations', [ConversationController::class, 'index'])
            ->name('agent.conversations.index');

        Route::post('conversations', [ConversationController::class, 'store'])
            ->name('agent.conversations.store');

        Route::get('conversations/{conversation}', [ConversationController::class, 'show'])
            ->name('agent.conversations.show');

        Route::delete('conversations/{conversation}', [ConversationController::class, 'destroy'])
            ->name('agent.conversations.destroy');

        Route::get('settings', [SettingsController::class, 'show'])
            ->name('agent.settings');
    });
