<?php

namespace Tests\Unit;

use App\Services\PayrollFactsValidator;
use App\Services\PayrollRuleEngineService;
use App\Services\RateResolverService;
use App\Services\RuleRateDependencyService;
use App\Services\WorkScheduleService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PayrollRuleEngineHttpSecurityTest extends TestCase
{
    public function test_internal_token_is_forwarded_without_exposing_it_in_payload(): void
    {
        config()->set('services.rule_engine.url', 'http://127.0.0.1:8081');
        config()->set('services.rule_engine.internal_token', 'internal-test-secret');
        config()->set('services.rule_engine.connect_timeout_seconds', 1);
        config()->set('services.rule_engine.timeout_seconds', 3);

        Http::fake(function ($request) {
            $this->assertSame('internal-test-secret', $request->header('X-Rule-Engine-Token')[0] ?? null);
            $this->assertStringNotContainsString('internal-test-secret', $request->body());

            return Http::response(['components' => [], 'summary' => []]);
        });

        $response = $this->service()->invoke(['schema_version' => '1.0']);

        $this->assertSame([], $response['components']);
        Http::assertSentCount(1);
    }

    private function service(): object
    {
        return new class(
            app(RateResolverService::class),
            app(RuleRateDependencyService::class),
            app(PayrollFactsValidator::class),
            app(WorkScheduleService::class),
        ) extends PayrollRuleEngineService {
            public function invoke(array $payload): array
            {
                return $this->callRuleEngine($payload);
            }
        };
    }
}
