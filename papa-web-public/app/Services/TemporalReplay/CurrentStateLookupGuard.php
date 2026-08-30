<?php

namespace App\Services\TemporalReplay;

use App\Exceptions\TemporalReplayException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

class CurrentStateLookupGuard
{
    private static bool $listenerRegistered = false;
    private static bool $active = false;
    private static array $violations = [];
    private static array $observedQueries = [];
    private static array $blockedCalls = [];
    private static int $queryCount = 0;

    private const FORBIDDEN_TABLES = [
        'salary', 'master_salary', 'users', 'profiles', 'presence', 'overtime', 'leave',
        'work_schedule_settings', 'rules', 'rule_versions', 'salary_components',
        'rule_version_components', 'payroll_rate_settings', 'company_taxes',
    ];

    public function begin(): void
    {
        $this->registerListener();
        self::$violations = [];
        self::$observedQueries = [];
        self::$blockedCalls = [];
        self::$queryCount = 0;
        self::$active = true;
    }

    public function finish(): array
    {
        self::$active = false;
        if (self::$violations !== []) {
            throw new TemporalReplayException(
                'REPLAY_CURRENT_STATE_ACCESS_BLOCKED',
                'Verification replay attempted a forbidden current-state lookup.',
                'database',
                ['violations' => self::$violations]
            );
        }
        return [
            'query_count' => self::$queryCount,
            'forbidden_lookup_count' => count(self::$violations),
            'observed_queries' => self::$observedQueries,
            'blocked_calls' => self::$blockedCalls,
            'violations' => [],
            'result' => 'PASS',
        ];
    }

    public function abort(): void
    {
        self::$active = false;
    }

    private function registerListener(): void
    {
        if (self::$listenerRegistered) {
            return;
        }
        DB::listen(function (QueryExecuted $query): void {
            if (!self::$active) {
                return;
            }
            self::$queryCount++;
            $sql = strtolower($query->sql);
            $observed = [
                'sql_sha256' => hash('sha256', $query->sql),
                'statement_type' => strtoupper((string) strtok(ltrim($query->sql), " \t\r\n")),
                'elapsed_milliseconds' => (string) $query->time,
            ];
            self::$observedQueries[] = $observed;
            foreach (self::FORBIDDEN_TABLES as $table) {
                if (preg_match('/(?<![a-z0-9_])`?' . preg_quote($table, '/') . '`?(?![a-z0-9_])/', $sql) === 1) {
                    $violation = ['table' => $table, 'sql_sha256' => $observed['sql_sha256']];
                    self::$violations[] = $violation;
                    self::$blockedCalls[] = $violation;
                }
            }
        });
        self::$listenerRegistered = true;
    }
}
