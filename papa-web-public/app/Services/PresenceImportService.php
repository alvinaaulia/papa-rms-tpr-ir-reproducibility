<?php

namespace App\Services;

use App\Models\Presence;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

class PresenceImportService
{
    private const HEADER_ALIASES = [
        'no.' => 'skip',
        'no' => 'skip',
        'tanggal' => 'date',
        'date' => 'date',
        'nama karyawan' => 'name',
        'nama' => 'name',
        'name' => 'name',
        'employee name' => 'name',
        'jam masuk' => 'check_in',
        'check in' => 'check_in',
        'check_in' => 'check_in',
        'jam pulang' => 'check_out',
        'check out' => 'check_out',
        'check_out' => 'check_out',
        'jumlah jam' => 'skip',
        'info masuk' => 'skip',
        'info pulang' => 'skip',
        'status' => 'skip',
        'action' => 'skip',
    ];

    /**
     * @return array<int, User>
     */
    private ?array $employeeCache = null;

    public function templateCsv(): string
    {
        $handle = fopen('php://temp', 'r+');
        fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($handle, [
            'No.',
            'Tanggal',
            'Nama Karyawan',
            'Jam Masuk',
            'Jam Pulang',
            'Jumlah Jam',
            'Info Masuk',
            'Info Pulang',
            'Status',
        ]);
        fputcsv($handle, [
            '1',
            '06/10/2025',
            'Adinda',
            '07:48:32',
            '17:30:00',
            '9h 42m',
            '',
            '',
            'Hadir',
        ]);

        rewind($handle);
        $content = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $content;
    }

    /**
     * @return array{imported: int, updated: int, skipped: int, errors: array<int, string>}
     */
    public function import(UploadedFile $file): array
    {
        $rows = $this->readRows($file);

        if ($rows === []) {
            throw new \RuntimeException('File kosong atau tidak memiliki data.');
        }

        $headerRow = array_shift($rows);
        $columnMap = $this->mapHeaders($headerRow);

        if (! isset($columnMap['date']) || ! isset($columnMap['name'])) {
            throw new \RuntimeException('Kolom "Tanggal" dan "Nama Karyawan" wajib ada. Gunakan template yang disediakan.');
        }

        $result = [
            'imported' => 0,
            'updated' => 0,
            'skipped' => 0,
            'errors' => [],
        ];

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;

            if ($this->isEmptyRow($row)) {
                continue;
            }

            $parsed = $this->parseRow($row, $columnMap, $rowNumber, $result['errors']);
            if ($parsed === null) {
                $result['skipped']++;
                continue;
            }

            $user = $this->resolveEmployee($parsed['name']);
            if (! $user) {
                $result['errors'][$rowNumber] = 'Karyawan tidak ditemukan (periksa nama karyawan).';
                $result['skipped']++;
                continue;
            }

            $existing = Presence::query()
                ->where('id_user', $user->id)
                ->whereDate('date', $parsed['date'])
                ->first();

            $payload = [
                'check_in' => $parsed['check_in'],
                'check_out' => $parsed['check_out'],
                'work_time' => $this->calculateWorkTime($parsed['check_in'], $parsed['check_out']),
            ];

            if ($existing) {
                $existing->update($payload);
                $result['updated']++;
            } else {
                Presence::create(array_merge($payload, [
                    'id_user' => $user->id,
                    'date' => $parsed['date'],
                ]));
                $result['imported']++;
            }
        }

        return $result;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function readRows(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (in_array($extension, ['csv', 'txt'], true)) {
            return $this->readCsvRows($file->getRealPath() ?: $file->path());
        }

        if ($extension === 'xlsx') {
            return $this->readXlsxRows($file->getRealPath() ?: $file->path());
        }

        throw new \RuntimeException('Format file tidak didukung. Gunakan .csv atau .xlsx.');
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function readCsvRows(string $path): array
    {
        $handle = fopen($path, 'r');
        if (! $handle) {
            throw new \RuntimeException('Tidak dapat membaca file CSV.');
        }

        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @return array<int, array<int, mixed>>
     */
    private function readXlsxRows(string $path): array
    {
        $rows = [];
        $reader = new XlsxReader();
        $reader->open($path);

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sparse = [];
                foreach ($row->cells as $index => $cell) {
                    $sparse[(int) $index] = $cell->getValue();
                }

                if ($sparse === []) {
                    $rows[] = [];
                    continue;
                }

                $maxIndex = max(array_keys($sparse));
                $dense = array_fill(0, $maxIndex + 1, null);
                foreach ($sparse as $index => $value) {
                    $dense[$index] = $value;
                }

                $rows[] = $dense;
            }

            break;
        }

        $reader->close();

        return $rows;
    }

    /**
     * @param  array<int, mixed>  $headerRow
     * @return array<string, int>
     */
    private function mapHeaders(array $headerRow): array
    {
        $map = [];

        foreach ($headerRow as $index => $header) {
            $normalized = $this->normalizeHeader((string) $header);
            $field = self::HEADER_ALIASES[$normalized] ?? null;
            if ($field !== null && $field !== 'skip') {
                $map[$field] = (int) $index;
            }
        }

        return $map;
    }

    private function normalizeHeader(string $header): string
    {
        $header = trim(mb_strtolower($header));
        $header = preg_replace('/\s+/', ' ', $header) ?? $header;

        return $header;
    }

    /**
     * @param  array<int, mixed>  $row
     * @param  array<string, int>  $columnMap
     * @param  array<int, string>  $errors
     * @return array{date: string, name: string, check_in: ?string, check_out: ?string}|null
     */
    private function parseRow(array $row, array $columnMap, int $rowNumber, array &$errors): ?array
    {
        $dateRaw = $this->cellValue($row, $columnMap['date'] ?? null);
        $name = $this->nullableString($this->cellValue($row, $columnMap['name'] ?? null));
        $checkInRaw = $this->cellValue($row, $columnMap['check_in'] ?? null);
        $checkOutRaw = $this->cellValue($row, $columnMap['check_out'] ?? null);

        if ($name === null) {
            $errors[$rowNumber] = 'Nama Karyawan wajib diisi.';
            return null;
        }

        try {
            $date = $this->parseDate($dateRaw);
        } catch (\Throwable) {
            $errors[$rowNumber] = 'Format tanggal tidak valid.';
            return null;
        }

        if ($date === null) {
            $errors[$rowNumber] = 'Tanggal wajib diisi.';
            return null;
        }

        try {
            $checkIn = $this->parseTime($checkInRaw);
            $checkOut = $this->parseTime($checkOutRaw);
        } catch (\Throwable) {
            $errors[$rowNumber] = 'Format jam masuk/pulang tidak valid.';
            return null;
        }

        if ($checkIn === null && $checkOut === null) {
            $errors[$rowNumber] = 'Minimal salah satu jam masuk atau jam pulang harus diisi.';
            return null;
        }

        return [
            'date' => $date,
            'name' => $name,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
        ];
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private function cellValue(array $row, ?int $index): mixed
    {
        if ($index === null || ! array_key_exists($index, $row)) {
            return null;
        }

        $value = $row[$index];

        if ($value instanceof \DateTimeInterface) {
            return $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            return $trimmed === '' ? null : $trimmed;
        }

        return $value;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->toDateString();
        }

        if (is_numeric($value)) {
            return $this->excelSerialToDate((float) $value);
        }

        $string = trim((string) $value);
        $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'm/d/Y'];

        foreach ($formats as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $string);
                if ($parsed !== false) {
                    return $parsed->toDateString();
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return Carbon::parse($string)->toDateString();
    }

    private function parseTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value) && $this->isEmptyTimeLabel($value)) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->format('H:i:s');
        }

        if (is_numeric($value)) {
            $seconds = (int) round(((float) $value - floor((float) $value)) * 86400);
            $hours = intdiv($seconds, 3600);
            $minutes = intdiv($seconds % 3600, 60);
            $secs = $seconds % 60;

            return sprintf('%02d:%02d:%02d', $hours, $minutes, $secs);
        }

        $string = trim((string) $value);
        $formats = ['H:i:s', 'H:i', 'G:i:s', 'G:i'];

        foreach ($formats as $format) {
            try {
                $parsed = Carbon::createFromFormat($format, $string);
                if ($parsed !== false) {
                    return $parsed->format('H:i:s');
                }
            } catch (\Throwable) {
                continue;
            }
        }

        throw new \InvalidArgumentException('Invalid time');
    }

    private function resolveEmployee(string $name): ?User
    {
        $normalizedName = mb_strtolower($name);

        foreach ($this->employees() as $employee) {
            if (mb_strtolower((string) $employee->name) === $normalizedName) {
                return $employee;
            }
        }

        return null;
    }

    private function isEmptyTimeLabel(string $value): bool
    {
        $normalized = mb_strtolower(trim($value));

        return in_array($normalized, [
            '-',
            'belum absen pulang',
            'not checked out yet',
            'belum absen',
        ], true);
    }

    /**
     * @return array<int, User>
     */
    private function employees(): array
    {
        if ($this->employeeCache !== null) {
            return $this->employeeCache;
        }

        $this->employeeCache = User::query()
            ->where('role', 'karyawan')
            ->get(['id', 'name', 'email'])
            ->all();

        return $this->employeeCache;
    }

    private function calculateWorkTime(?string $checkIn, ?string $checkOut): ?int
    {
        if ($checkIn === null || $checkOut === null) {
            return null;
        }

        $in = Carbon::createFromFormat('H:i:s', $checkIn);
        $out = Carbon::createFromFormat('H:i:s', $checkOut);

        if ($out->lessThanOrEqualTo($in)) {
            return null;
        }

        return (int) $out->diffInMinutes($in);
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    private function excelSerialToDate(float $serial): string
    {
        $base = Carbon::create(1899, 12, 30);
        $days = (int) floor($serial);

        return $base->copy()->addDays($days)->toDateString();
    }
}
