<?php

namespace App\Modules\AI\Application\Services;

use App\Modules\AI\Application\Agents\GeneralAssistant;
use App\Modules\AI\Domain\Exceptions\AiProviderNotConfiguredException;
use App\Modules\AI\Domain\Exceptions\UnsupportedAiProviderException;

class ProviderManager
{
    public function defaultProvider(): string
    {
        $provider = strtolower(trim((string) config('ai.default', 'gemini')));

        return $provider !== '' ? $provider : 'gemini';
    }

    /**
     * @return list<string>
     */
    public function allowedProviders(): array
    {
        /** @var list<string> $providers */
        $providers = (array) config('ai.assistant.allowed_providers', ['gemini', 'openai', 'anthropic']);

        return array_values(array_map(
            static fn (mixed $item): string => strtolower(trim((string) $item)),
            $providers,
        ));
    }

    /**
     * @throws UnsupportedAiProviderException
     */
    public function resolveProvider(?string $provider = null): string
    {
        $candidate = $provider !== null && trim($provider) !== ''
            ? strtolower(trim($provider))
            : $this->defaultProvider();

        if (! in_array($candidate, $this->allowedProviders(), true) || ! is_array(config("ai.providers.{$candidate}"))) {
            throw new UnsupportedAiProviderException($candidate);
        }

        return $candidate;
    }

    public function resolveModel(string $provider, ?string $model = null): string
    {
        if ($model !== null && trim($model) !== '') {
            return trim($model);
        }

        $providerSpecific = config("ai.assistant.provider_models.{$provider}");

        if (is_string($providerSpecific) && trim($providerSpecific) !== '') {
            return trim($providerSpecific);
        }

        if ($provider === $this->defaultProvider()) {
            $assistantModel = config('ai.assistant.model');

            if (is_string($assistantModel) && trim($assistantModel) !== '') {
                return trim($assistantModel);
            }
        }

        $providerDefault = config("ai.providers.{$provider}.models.text.default");

        if (is_string($providerDefault) && trim($providerDefault) !== '') {
            return trim($providerDefault);
        }

        return 'gemini-3.8-flash';
    }

    public function isConfigured(string $provider): bool
    {
        $driver = (string) config("ai.providers.{$provider}.driver", $provider);

        if ($driver === 'ollama') {
            return is_string(config("ai.providers.{$provider}.url")) && trim((string) config("ai.providers.{$provider}.url")) !== '';
        }

        $key = config("ai.providers.{$provider}.key");

        return is_string($key) && trim($key) !== '';
    }

    /**
     * @throws AiProviderNotConfiguredException
     */
    public function ensureConfigured(string $provider, bool $allowWhenFaked = true): void
    {
        if ($allowWhenFaked && GeneralAssistant::isFaked()) {
            return;
        }

        if (! $this->isConfigured($provider)) {
            throw new AiProviderNotConfiguredException($provider);
        }
    }

    /**
     * Return safe public metadata about AI settings without exposing any credentials.
     *
     * @return array{
     *     default_provider: string,
     *     default_model: string,
     *     max_tokens: int,
     *     temperature: float,
     *     timeout: int,
     *     max_steps: int,
     *     max_context_messages: int,
     *     max_message_length: int,
     *     streaming_supported: bool,
     *     providers: list<array{name: string, driver: string, default_model: string, configured: bool, is_default: bool}>
     * }
     */
    public function settingsSummary(): array
    {
        $defaultProvider = $this->defaultProvider();
        $providers = [];

        foreach ($this->allowedProviders() as $providerName) {
            $providerConfig = config("ai.providers.{$providerName}");

            if (! is_array($providerConfig)) {
                continue;
            }

            $providers[] = [
                'name' => $providerName,
                'driver' => (string) ($providerConfig['driver'] ?? $providerName),
                'default_model' => $this->resolveModel($providerName),
                'configured' => $this->isConfigured($providerName),
                'is_default' => $providerName === $defaultProvider,
            ];
        }

        return [
            'default_provider' => $defaultProvider,
            'default_model' => $this->resolveModel($defaultProvider),
            'max_tokens' => max(1, (int) config('ai.assistant.max_tokens', 4096)),
            'temperature' => (float) config('ai.assistant.temperature', 0.3),
            'timeout' => max(5, (int) config('ai.assistant.timeout', 60)),
            'max_steps' => max(1, (int) config('ai.assistant.max_steps', 8)),
            'max_context_messages' => max(1, (int) config('ai.assistant.max_context_messages', 40)),
            'max_message_length' => max(100, (int) config('ai.assistant.max_message_length', 4000)),
            'streaming_supported' => true,
            'providers' => $providers,
        ];
    }
}
