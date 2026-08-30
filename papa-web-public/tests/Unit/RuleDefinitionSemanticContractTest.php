<?php

namespace Tests\Unit;

use App\Services\RuleDefinitionValidator;
use Carbon\Carbon;
use ReflectionMethod;
use Tests\TestCase;

class RuleDefinitionSemanticContractTest extends TestCase
{
    public function test_date_parser_accepts_only_canonical_calendar_date(): void
    {
        $validator = app(RuleDefinitionValidator::class);
        $method = new ReflectionMethod($validator, 'parseOptionalDate');
        $method->setAccessible(true);

        $errors = [];
        $valid = $method->invokeArgs($validator, ['2026-08-01', 'definition.meta.effective_date', &$errors, false]);
        $this->assertInstanceOf(Carbon::class, $valid);
        $this->assertSame([], $errors);

        $errors = [];
        $invalid = $method->invokeArgs($validator, ['August 1, 2026', 'definition.meta.effective_date', &$errors, false]);
        $this->assertNull($invalid);
        $this->assertArrayHasKey('definition.meta.effective_date', $errors);
    }

    public function test_string_operator_contract_keeps_contains_without_expanding_boolean(): void
    {
        $validator = app(RuleDefinitionValidator::class);
        $method = new ReflectionMethod($validator, 'allowedOperatorsForType');
        $method->setAccessible(true);

        $strings = $method->invoke($validator, 'string');
        $booleans = $method->invoke($validator, 'boolean');

        $this->assertContains('CONTAINS', $strings);
        $this->assertNotContains('STARTS_WITH', $strings);
        $this->assertNotContains('ENDS_WITH', $strings);
        $this->assertSame(['==', '!='], $booleans);
    }
}
