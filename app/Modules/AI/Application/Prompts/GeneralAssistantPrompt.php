<?php

namespace App\Modules\AI\Application\Prompts;

use App\Models\User;
use App\Modules\AI\Application\Services\ContextService;

class GeneralAssistantPrompt
{
    /**
     * Build the full system instructions for the given user context.
     */
    public static function build(User $actor, ContextService $contextService): string
    {
        /** @var array{identity: string, core_rules: list<string>} $template */
        $template = require __DIR__.'/general-assistant.php';

        $rules = implode("\n", array_map(
            static fn (string $rule, int $index): string => ($index + 1).". {$rule}",
            $template['core_rules'],
            array_keys($template['core_rules']),
        ));

        $userContextJson = json_encode(
            $contextService->buildUserContext($actor),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        return implode("\n\n", [
            $template['identity'],
            "## القواعد التشغيلية والأمنية الصارمة:\n{$rules}",
            "## سياق المستخدم الحالي (للمرجعية وتحديد الصلاحيات فقط):\n{$userContextJson}",
        ]);
    }
}
