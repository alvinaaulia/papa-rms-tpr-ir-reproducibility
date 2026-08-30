<?php

namespace App\Services;

use App\Models\Rules\CompanyTax;
use App\Models\Rules\SalaryComponent;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class RuleDefinitionValidator
{
    private const MAX_CONDITION_LEAF_COUNT = 50;

    /**
     * @return array<string,array{type:string,values?:array<int,string>}>
     */
    // Daftar field dasar yang boleh dipakai pada kondisi rule beserta tipe datanya.
    private function baseFieldRegistry(): array
    {
        return [
            'employee.status' => [
                'type' => 'string',
                'values' => ['aktif', 'nonaktif', 'tetap', 'freelance'],
            ],
            'employee.contract_type' => [
                'type' => 'string',
                'values' => ['karyawan_tetap', 'freelancer'],
            ],
            'employee.has_npwp' => ['type' => 'boolean'],
            'employee.ptkp_status' => [
                'type' => 'string',
                'values' => CompanyTax::ptkpScopeValues(),
            ],
            'employee.grade' => ['type' => 'string'],
            'employee.join_date' => ['type' => 'date'],
            'employee.years_of_service' => ['type' => 'numeric'],
            'employee.performance_score' => ['type' => 'numeric'],
            'employee.basic_salary' => ['type' => 'numeric'],
            'attendance.days_present' => ['type' => 'numeric'],
            'attendance.work_hours' => ['type' => 'numeric'],
            'attendance.work_minutes' => ['type' => 'numeric'],
            'attendance.days_absent' => ['type' => 'numeric'],
            'attendance.late_minutes' => ['type' => 'numeric'],
            'attendance.unpaid_leave_days' => ['type' => 'numeric'],
            'attendance.overtime_minutes' => ['type' => 'numeric'],
            'attendance.overtime_hours' => ['type' => 'numeric'],
        ];
    }

    /**
     * @param array<string,mixed> $definition
     */
    // Pintu utama validasi definisi rule sebelum rule disimpan, diajukan, atau dijalankan.
    public function validate(array $definition, ?Carbon $effectiveAt = null, string $context = 'save'): void
    {
        $errors = [];
        $runtime = $this->buildRuntimeRegistry($effectiveAt);

        $this->validateMeta($definition, $errors);
        $this->validateConditions($definition['conditions'] ?? null, $runtime, $errors);
        $this->validateAction($definition['action'] ?? null, $runtime, $errors);

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @return array{base:array<string,array{type:string,values?:array<int,string>}>,rates:array<string,bool>,components:array<string,bool>,action_components:array<string,bool>}
     */
    // Menyusun daftar field, rate aktif, dan komponen aktif yang valid pada tanggal rule berlaku.
    private function buildRuntimeRegistry(?Carbon $effectiveAt = null): array
    {
        /** @var RateResolverService $rateResolver */
        $rateResolver = app(RateResolverService::class);

        $components = SalaryComponent::query()
            ->where('is_active', true)
            ->pluck('component_code')
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $componentVariables = array_values(array_unique(array_merge(
            ['BASIC_SALARY', 'OVERTIME_PAY', 'TH_R', 'THR'],
            $components
        )));

        return [
            'base' => $this->baseFieldRegistry(),
            'rates' => $rateResolver->activeRateKeyMap($effectiveAt),
            'components' => array_fill_keys($componentVariables, true),
            'action_components' => array_fill_keys($components, true),
        ];
    }

    /**
     * @param array<string,mixed> $definition
     * @param array<string,array<int,string>> $errors
     */
    // Memvalidasi metadata rule seperti prioritas, tanggal berlaku, dan tanggal berakhir.
    private function validateMeta(array $definition, array &$errors): void
    {
        $meta = $definition['meta'] ?? [];
        if ($meta !== null && !is_array($meta)) {
            $this->addError($errors, 'definition.meta', 'Meta rule harus berupa object.');
            return;
        }

        if (!is_array($meta)) {
            return;
        }

        $priority = strtoupper(trim((string) ($meta['priority'] ?? 'NORMAL')));
        if ($priority !== '' && !in_array($priority, ['HIGH', 'NORMAL', 'LOW'], true)) {
            $this->addError($errors, 'definition.meta.priority', 'Priority rule hanya boleh HIGH, NORMAL, atau LOW.');
        }

        $effectiveDate = $this->parseOptionalDate($meta['effective_date'] ?? null, 'definition.meta.effective_date', $errors);
        $endDate = $this->parseOptionalDate($meta['end_date'] ?? null, 'definition.meta.end_date', $errors);

        if ($effectiveDate && $endDate && $endDate->lt($effectiveDate)) {
            $this->addError($errors, 'definition.meta.end_date', 'Tanggal berakhir tidak boleh sebelum tanggal berlaku.');
        }
    }

    /**
     * @param array{base:array<string,array{type:string,values?:array<int,string>}>,rates:array<string,bool>,components:array<string,bool>} $runtime
     * @param array<string,array<int,string>> $errors
     */
    // Memastikan rule memiliki kondisi yang lengkap dan jumlah kondisinya masih wajar.
    private function validateConditions(mixed $conditions, array $runtime, array &$errors): void
    {
        if (!is_array($conditions) || empty($conditions)) {
            $this->addError($errors, 'definition.conditions', 'Rule harus memiliki minimal satu kondisi.');
            return;
        }

        $leafCount = $this->validateConditionNode($conditions, $runtime, $errors, 'definition.conditions');
        if ($leafCount < 1) {
            $this->addError($errors, 'definition.conditions', 'Rule harus memiliki minimal satu kondisi yang lengkap.');
        }

        if ($leafCount > self::MAX_CONDITION_LEAF_COUNT) {
            $this->addError(
                $errors,
                'definition.conditions',
                'Jumlah kondisi terlalu banyak. Maksimal ' . self::MAX_CONDITION_LEAF_COUNT . ' kondisi.'
            );
        }
    }

    /**
     * @param array{base:array<string,array{type:string,values?:array<int,string>}>,rates:array<string,bool>,components:array<string,bool>} $runtime
     * @param array<string,array<int,string>> $errors
     */
    // Membaca node kondisi, baik group AND/OR maupun kondisi tunggal, secara rekursif.
    private function validateConditionNode(mixed $node, array $runtime, array &$errors, string $path): int
    {
        if (!is_array($node) || empty($node)) {
            $this->addError($errors, $path, 'Kondisi tidak boleh kosong.');
            return 0;
        }

        if (array_is_list($node)) {
            $count = 0;
            foreach ($node as $index => $child) {
                $count += $this->validateConditionNode($child, $runtime, $errors, "{$path}.{$index}");
            }

            return $count;
        }

        if (isset($node['rules'])) {
            $type = strtoupper(trim((string) ($node['type'] ?? 'AND')));
            if (!in_array($type, ['AND', 'OR'], true)) {
                $this->addError($errors, "{$path}.type", 'Tipe group kondisi hanya boleh AND atau OR.');
            }

            if (!is_array($node['rules']) || empty($node['rules'])) {
                $this->addError($errors, "{$path}.rules", 'Group kondisi harus memiliki minimal satu child condition.');
                return 0;
            }

            $count = 0;
            foreach ($node['rules'] as $index => $child) {
                $count += $this->validateConditionNode($child, $runtime, $errors, "{$path}.rules.{$index}");
            }

            return $count;
        }

        $this->validateConditionLeaf($node, $runtime, $errors, $path);
        return 1;
    }

    /**
     * @param array<string,mixed> $node
     * @param array{base:array<string,array{type:string,values?:array<int,string>}>,rates:array<string,bool>,components:array<string,bool>} $runtime
     * @param array<string,array<int,string>> $errors
     */
    // Memvalidasi satu baris kondisi: field, operator, dan value harus saling cocok.
    private function validateConditionLeaf(array $node, array $runtime, array &$errors, string $path): void
    {
        $field = trim((string) ($node['field'] ?? ''));
        $operator = strtoupper(trim((string) ($node['operator'] ?? '')));

        if ($field === '') {
            $this->addError($errors, "{$path}.field", 'Field kondisi wajib dipilih.');
            return;
        }

        if ($operator === '') {
            $this->addError($errors, "{$path}.operator", 'Operator kondisi wajib dipilih.');
            return;
        }

        $fieldMeta = $this->resolveFieldMeta($field, $runtime, $errors, "{$path}.field");
        if ($fieldMeta === null) {
            return;
        }

        $allowedOperators = $this->allowedOperatorsForType($fieldMeta['type']);
        if (!in_array($operator, $allowedOperators, true)) {
            $this->addError(
                $errors,
                "{$path}.operator",
                "Operator {$operator} tidak valid untuk field {$field}."
            );
            return;
        }

        if (!array_key_exists('value', $node)) {
            $this->addError($errors, "{$path}.value", 'Value kondisi wajib diisi.');
            return;
        }

        $this->validateConditionValue($node['value'], $fieldMeta, $operator, $errors, "{$path}.value", $field);
    }

    /**
     * @param array{type:string,values?:array<int,string>} $fieldMeta
     * @param array<string,array<int,string>> $errors
     */
    // Menentukan apakah value kondisi harus berupa satu nilai atau daftar nilai.
    private function validateConditionValue(mixed $value, array $fieldMeta, string $operator, array &$errors, string $path, string $field): void
    {
        $expectsList = in_array($operator, ['IN', 'NOT_IN'], true);
        if ($expectsList) {
            if (!is_array($value) || empty($value)) {
                $this->addError($errors, $path, "Operator {$operator} membutuhkan value berupa list.");
                return;
            }

            foreach (array_values($value) as $index => $item) {
                $this->validateScalarConditionValue($item, $fieldMeta, $errors, "{$path}.{$index}", $field);
            }
            return;
        }

        if (is_array($value)) {
            $this->addError($errors, $path, "Operator {$operator} membutuhkan satu value, bukan list.");
            return;
        }

        $this->validateScalarConditionValue($value, $fieldMeta, $errors, $path, $field);
    }

    /**
     * @param array{type:string,values?:array<int,string>} $fieldMeta
     * @param array<string,array<int,string>> $errors
     */
    // Memastikan nilai kondisi sesuai tipe field: angka, boolean, tanggal, atau teks pilihan.
    private function validateScalarConditionValue(mixed $value, array $fieldMeta, array &$errors, string $path, string $field): void
    {
        if ($value === null || $value === '') {
            $this->addError($errors, $path, "Value untuk {$field} tidak boleh kosong.");
            return;
        }

        $type = $fieldMeta['type'];
        if ($type === 'numeric') {
            if (!is_numeric($value)) {
                $this->addError($errors, $path, "Value untuk {$field} harus berupa angka.");
            }
            return;
        }

        if ($type === 'boolean') {
            if (!is_bool($value)) {
                $this->addError($errors, $path, "Value untuk {$field} harus boolean true/false.");
            }
            return;
        }

        if ($type === 'date') {
            $this->parseOptionalDate($value, $path, $errors, false);
            return;
        }

        if (!is_scalar($value)) {
            $this->addError($errors, $path, "Value untuk {$field} harus berupa teks.");
            return;
        }

        $allowedValues = $fieldMeta['values'] ?? [];
        if ($allowedValues !== [] && !in_array((string) $value, $allowedValues, true)) {
            $this->addError(
                $errors,
                $path,
                "Value untuk {$field} harus salah satu dari: " . implode(', ', $allowedValues) . '.'
            );
        }
    }

    /**
     * @param array{base:array<string,array{type:string,values?:array<int,string>}>,rates:array<string,bool>,components:array<string,bool>} $runtime
     * @param array<string,array<int,string>> $errors
     */
    // Memvalidasi aksi rule: tipe aksi, komponen target, dan formula perhitungan.
    private function validateAction(mixed $action, array $runtime, array &$errors): void
    {
        if (!is_array($action) || empty($action)) {
            $this->addError($errors, 'definition.action', 'Action rule wajib diisi.');
            return;
        }

        $type = strtoupper(trim((string) ($action['type'] ?? '')));
        if (!in_array($type, ['SET_COMPONENT', 'ADD_COMPONENT'], true)) {
            $this->addError($errors, 'definition.action.type', 'Action type hanya boleh SET_COMPONENT atau ADD_COMPONENT.');
        }

        $code = strtoupper(trim((string) ($action['code'] ?? '')));
        if ($code === '') {
            $this->addError($errors, 'definition.action.code', 'Action code wajib diisi.');
        } elseif (!isset($runtime['action_components'][$code])) {
            $this->addError(
                $errors,
                'definition.action.code',
                "Action code {$code} tidak terdaftar sebagai komponen gaji aktif."
            );
        }

        $formula = trim((string) ($action['formula'] ?? ''));
        if ($formula === '') {
            $this->addError($errors, 'definition.action.formula', 'Formula action wajib diisi.');
            return;
        }

        $this->validateFormula($formula, $runtime, $errors);
    }

    /**
     * @param array{base:array<string,array{type:string,values?:array<int,string>}>,rates:array<string,bool>,components:array<string,bool>} $runtime
     * @param array<string,array<int,string>> $errors
     */
    // Memeriksa struktur formula agar hanya memakai angka, operator, dan variable numeric yang valid.
    private function validateFormula(string $formula, array $runtime, array &$errors): void
    {
        if (mb_strlen($formula) > 1000) {
            $this->addError($errors, 'definition.action.formula', 'Formula terlalu panjang. Maksimal 1000 karakter.');
            return;
        }

        $tokens = $this->tokenizeFormula($formula, $errors);
        if ($tokens === []) {
            $this->addError($errors, 'definition.action.formula', 'Formula action wajib diisi.');
            return;
        }

        $depth = 0;
        $expectOperand = true;
        $previousBinaryOperator = null;

        foreach ($tokens as $index => $token) {
            $type = $token['type'];
            $value = $token['value'];

            if ($type === 'identifier') {
                if (!$expectOperand) {
                    $this->addError($errors, 'definition.action.formula', "Operator hilang sebelum {$value}.");
                    return;
                }

                $meta = $this->resolveFieldMeta($value, $runtime, $errors, 'definition.action.formula');
                if ($meta !== null && $meta['type'] !== 'numeric') {
                    $this->addError($errors, 'definition.action.formula', "Variabel {$value} tidak boleh dipakai dalam formula karena bukan numeric.");
                }

                $expectOperand = false;
                $previousBinaryOperator = null;
                continue;
            }

            if ($type === 'number') {
                if (!$expectOperand) {
                    $this->addError($errors, 'definition.action.formula', "Operator hilang sebelum angka {$value}.");
                    return;
                }

                if ($previousBinaryOperator === '/' && (float) $value == 0.0) {
                    $this->addError($errors, 'definition.action.formula', 'Formula tidak boleh membagi langsung dengan nol.');
                }

                $expectOperand = false;
                $previousBinaryOperator = null;
                continue;
            }

            if ($value === '(') {
                if (!$expectOperand) {
                    $this->addError($errors, 'definition.action.formula', 'Operator hilang sebelum tanda kurung buka.');
                    return;
                }

                $depth++;
                $previousBinaryOperator = null;
                continue;
            }

            if ($value === ')') {
                if ($expectOperand) {
                    $this->addError($errors, 'definition.action.formula', 'Tanda kurung tutup tidak boleh muncul setelah operator.');
                    return;
                }

                if ($depth <= 0) {
                    $this->addError($errors, 'definition.action.formula', 'Tanda kurung formula tidak seimbang.');
                    return;
                }

                $depth--;
                $expectOperand = false;
                $previousBinaryOperator = null;
                continue;
            }

            if (in_array($value, ['+', '-'], true) && $expectOperand) {
                $previousBinaryOperator = null;
                continue;
            }

            if (!in_array($value, ['+', '-', '*', '/'], true)) {
                $this->addError($errors, 'definition.action.formula', "Token formula {$value} tidak valid.");
                return;
            }

            if ($expectOperand) {
                $this->addError($errors, 'definition.action.formula', "Operator {$value} tidak boleh muncul di posisi ini.");
                return;
            }

            $expectOperand = true;
            $previousBinaryOperator = $value;
        }

        if ($depth !== 0) {
            $this->addError($errors, 'definition.action.formula', 'Tanda kurung formula tidak seimbang.');
        }

        if ($expectOperand) {
            $this->addError($errors, 'definition.action.formula', 'Formula tidak boleh diakhiri dengan operator.');
        }
    }

    /**
     * @param array<string,array<int,string>> $errors
     * @return array<int,array{type:string,value:string}>
     */
    // Memecah formula menjadi token agar sistem bisa mendeteksi variable/operator yang salah.
    private function tokenizeFormula(string $formula, array &$errors): array
    {
        $tokens = [];
        $offset = 0;
        $length = strlen($formula);

        while ($offset < $length) {
            if (preg_match('/\s+/A', substr($formula, $offset), $matches)) {
                $offset += strlen($matches[0]);
                continue;
            }

            $chunk = substr($formula, $offset);

            if (preg_match('/[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*/A', $chunk, $matches)) {
                $tokens[] = ['type' => 'identifier', 'value' => $matches[0]];
                $offset += strlen($matches[0]);
                continue;
            }

            if (preg_match('/(?:\d+(?:\.\d+)?|\.\d+)/A', $chunk, $matches)) {
                $tokens[] = ['type' => 'number', 'value' => $matches[0]];
                $offset += strlen($matches[0]);
                continue;
            }

            $char = $formula[$offset];
            if (in_array($char, ['+', '-', '*', '/', '(', ')'], true)) {
                $tokens[] = ['type' => 'operator', 'value' => $char];
                $offset++;
                continue;
            }

            $this->addError($errors, 'definition.action.formula', "Formula mengandung karakter tidak valid '{$char}' pada posisi " . ($offset + 1) . '.');
            return [];
        }

        return $tokens;
    }

    /**
     * @param array{base:array<string,array{type:string,values?:array<int,string>}>,rates:array<string,bool>,components:array<string,bool>} $runtime
     * @param array<string,array<int,string>> $errors
     * @return array{type:string,values?:array<int,string>}|null
     */
    // Mencocokkan nama field dengan daftar variable yang dikenal oleh payroll rule engine.
    private function resolveFieldMeta(string $field, array $runtime, array &$errors, string $path): ?array
    {
        if (isset($runtime['base'][$field])) {
            return $runtime['base'][$field];
        }

        if (str_starts_with($field, 'rates.')) {
            $rateKey = substr($field, 6);
            if ($rateKey === '' || strtolower($rateKey) !== $rateKey) {
                $this->addError($errors, $path, "Rate variable {$field} harus memakai format rates.nama_rate huruf kecil.");
                return null;
            }

            if (!isset($runtime['rates'][$rateKey])) {
                $this->addError($errors, $path, "Rate variable {$field} tidak memiliki versi aktif.");
                return null;
            }

            return ['type' => 'numeric'];
        }

        if (str_starts_with($field, 'components.')) {
            $componentCode = substr($field, 11);
            if ($componentCode === '' || strtoupper($componentCode) !== $componentCode) {
                $this->addError($errors, $path, "Component variable {$field} harus memakai format components.KODE_KOMPONEN.");
                return null;
            }

            if (!isset($runtime['components'][$componentCode])) {
                $this->addError($errors, $path, "Component variable {$field} tidak terdaftar sebagai komponen aktif.");
                return null;
            }

            return ['type' => 'numeric'];
        }

        $this->addError($errors, $path, "Field {$field} tidak dikenal oleh payroll rule engine.");
        return null;
    }

    /**
     * @return array<int,string>
     */
    // Menentukan operator yang boleh dipakai berdasarkan tipe data field.
    private function allowedOperatorsForType(string $type): array
    {
        return match ($type) {
            'numeric' => ['==', '!=', '>', '<', '>=', '<=', 'IN', 'NOT_IN'],
            'date' => ['==', '!=', '>', '<', '>=', '<=', 'IN', 'NOT_IN'],
            'boolean' => ['==', '!='],
            default => ['==', '!=', 'IN', 'NOT_IN', 'CONTAINS'],
        };
    }

    /**
     * @param array<string,array<int,string>> $errors
     */
    // Mengubah input tanggal menjadi Carbon dan menandai error jika formatnya tidak valid.
    private function parseOptionalDate(mixed $value, string $path, array &$errors, bool $allowBlank = true): ?Carbon
    {
        if ($allowBlank && ($value === null || $value === '')) {
            return null;
        }

        if ($value === null || $value === '') {
            $this->addError($errors, $path, 'Tanggal wajib diisi.');
            return null;
        }

        try {
            $raw = (string) $value;
            $parsed = Carbon::createFromFormat('!Y-m-d', $raw);
            if ($parsed === false || $parsed->format('Y-m-d') !== $raw) {
                throw new \InvalidArgumentException('Non-canonical date.');
            }

            return $parsed->startOfDay();
        } catch (\Throwable) {
            $this->addError($errors, $path, 'Format tanggal tidak valid.');
            return null;
        }
    }

    /**
     * @param array<string,array<int,string>> $errors
     */
    // Mengumpulkan pesan error validasi tanpa menduplikasi pesan yang sama.
    private function addError(array &$errors, string $key, string $message): void
    {
        $errors[$key] ??= [];
        if (!in_array($message, $errors[$key], true)) {
            $errors[$key][] = $message;
        }
    }
}
