<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

/** Performs conservative, pre-runtime conflict checks over a rule set. */
class RuleConflictAnalyzer
{
    /** @param array<int,array<string,mixed>> $definitions */
    public function validateDefinitionSet(array $definitions): void
    {
        $targets = [];
        $fingerprints = [];

        foreach (array_values($definitions) as $index => $definition) {
            $action = is_array($definition['action'] ?? null) ? $definition['action'] : [];
            $meta = is_array($definition['meta'] ?? null) ? $definition['meta'] : [];
            $code = strtoupper(trim((string) ($action['code'] ?? '')));
            $type = strtoupper(trim((string) ($action['type'] ?? '')));
            $priority = match (strtoupper(trim((string) ($meta['priority'] ?? 'NORMAL')))) {
                'HIGH' => 100,
                'LOW' => 10,
                default => 50,
            };
            $start = trim((string) ($meta['effective_date'] ?? '')) ?: '0001-01-01';
            $end = trim((string) ($meta['end_date'] ?? '')) ?: '9999-12-31';

            if ($code === '' || ! in_array($type, ['SET_COMPONENT', 'ADD_COMPONENT'], true)) {
                continue; // Shape errors remain the responsibility of RuleDefinitionValidator.
            }

			$fingerprintPayload = [
                'conditions' => $definition['conditions'] ?? null,
                'action' => $action,
                'priority' => $priority,
                'start' => $start,
                'end' => $end,
			];
			$this->canonicalize($fingerprintPayload);
			$fingerprint = hash('sha256', json_encode($fingerprintPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            if (isset($fingerprints[$fingerprint])) {
                throw ValidationException::withMessages([
                    'definition' => ["[DUPLICATE_RULE] Rule pada index {$index} menduplikasi rule {$fingerprints[$fingerprint]}."],
                ]);
            }
            $fingerprints[$fingerprint] = $index;
            $targets[$code][] = compact('index', 'type', 'priority', 'start', 'end');
        }

        foreach ($targets as $code => $entries) {
            for ($left = 0; $left < count($entries); $left++) {
                for ($right = $left + 1; $right < count($entries); $right++) {
                    $a = $entries[$left];
                    $b = $entries[$right];
                    if ($a['end'] < $b['start'] || $b['end'] < $a['start']) {
                        continue;
                    }
                    if ($a['type'] !== $b['type']) {
                        throw ValidationException::withMessages([
                            'definition.action.code' => ["[MIXED_ACTION_CONFLICT] {$code} tidak boleh memiliki SET_COMPONENT dan ADD_COMPONENT pada periode yang bertumpang tindih."],
                        ]);
                    }
                    if ($a['type'] === 'SET_COMPONENT' && $a['priority'] === $b['priority']) {
                        throw ValidationException::withMessages([
                            'definition.meta.priority' => ["[PRIORITY_TIE] Dua SET_COMPONENT untuk {$code} memiliki priority {$a['priority']} pada periode yang bertumpang tindih."],
                        ]);
                    }
                }
            }
        }
    }

	private function canonicalize(mixed &$value): void
	{
		if (! is_array($value)) {
			return;
		}
		foreach ($value as &$child) {
			$this->canonicalize($child);
		}
		if (array_is_list($value)) {
			usort($value, fn (mixed $left, mixed $right): int => strcmp(
				json_encode($left, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
				json_encode($right, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
			));
			return;
		}
		ksort($value, SORT_STRING);
	}
}
