<?php

namespace App\Providers;

use App\Services\AI\AIProviderInterface;
use App\Services\AI\AIService;
use App\Services\AI\FinancialContextService;
use App\Services\AI\OpenAICompatibleProvider;
use App\Services\AI\OllamaProvider;
use App\Services\AI\ReceiptExtractionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->registerAiServices();
    }

    /**
     * Register layanan AI open-source (Ollama / OpenAI-compatible).
     */
    protected function registerAiServices(): void
    {
        $this->app->singleton(AIProviderInterface::class, function ($app) {
            $config = $app['config']->get('ai');
            $provider = $config['provider'] ?? 'ollama';

            return match ($provider) {
                'openai-compatible' => new OpenAICompatibleProvider(
                    baseUrl: $config['base_url'],
                    model: $config['model'],
                    timeout: $config['timeout'],
                    maxTokens: $config['max_tokens'],
                    temperature: $config['temperature'],
                    apiKey: $config['api_key'] ?? '',
                ),
                default => new OllamaProvider(
                    baseUrl: $config['base_url'],
                    model: $config['model'],
                    timeout: $config['timeout'],
                    maxTokens: $config['max_tokens'],
                    temperature: $config['temperature'],
                ),
            };
        });

        $this->app->singleton(FinancialContextService::class, function ($app) {
            return new FinancialContextService();
        });

        $this->app->singleton(AIService::class, function ($app) {
            $config = $app['config']->get('ai');

            return new AIService(
                provider: $app->make(AIProviderInterface::class),
                contextService: $app->make(FinancialContextService::class),
                enabled: (bool) ($config['enabled'] ?? false),
                systemPrompt: $config['system_prompt'],
            );
        });

        $this->app->singleton(ReceiptExtractionService::class, function ($app) {
            $config = $app['config']->get('ai');

            return new ReceiptExtractionService(
                provider: $app->make(AIProviderInterface::class),
                enabled: (bool) ($config['receipt']['enabled'] ?? false),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
