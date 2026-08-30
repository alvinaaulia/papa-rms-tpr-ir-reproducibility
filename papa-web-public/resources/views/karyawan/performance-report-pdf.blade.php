<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Kinerja Saya</title>
    @if (!empty($is_pdf) && !empty($inline_css))
        <style>{!! $inline_css !!}</style>
    @else
        <link rel="stylesheet" href="{{ asset('css/director/performance-report-pdf.css') }}">
    @endif
</head>
<body>
    @php
        $companyName = 'CV MASCITRA TEKNOLOGI INDONESIA';
        $reportTitle = 'LAPORAN RIWAYAT KINERJA KARYAWAN';

        $employeeName = $employee_name ?? '—';
        $employeeNip = $employee_nip ?? null;
        $employeePosition = $employee_position ?? null;
        $employeeDivision = $employee_division ?? null;

        $periodeMonth = $periode_month ?? '';
        $periodeYear = $periode_year ?? '';
        $printedAt = $printed_at ?? now();

        $periodeLabel = trim(collect([$periodeMonth, $periodeYear])->filter()->join(' '));
        if ($periodeLabel === '') {
            $periodeLabel = 'Semua Periode';
        }

        $rows = collect($summaries ?? []);

        $category = function ($score) {
            $v = (float) $score;
            if ($v >= 90) return 'Sangat Baik';
            if ($v >= 80) return 'Baik';
            if ($v >= 70) return 'Cukup';
            if ($v >= 60) return 'Buruk';
            return 'Sangat Buruk';
        };

        $maxRow = $rows->sortByDesc('final_score')->first();
        $minRow = $rows->sortBy('final_score')->first();

        $periodeText = function ($r) {
            if (!$r) return '-';
            $m = data_get($r, 'periode_month', '');
            $y = data_get($r, 'periode_year', '');
            $m3 = mb_substr((string) $m, 0, 3, 'UTF-8');
            return trim($m3.' '.$y) ?: '-';
        };
    @endphp

    <div class="container">
        <div class="header">
            <h1 style="margin-bottom:4px">{{ $companyName }}</h1>
            <div style="font-weight:800; font-size:14px; margin-bottom:10px">{{ $reportTitle }}</div>
        </div>

        <div class="section">
            <div class="employee-info" style="margin-bottom: 14px;">
                <table class="info-table" style="width:100%">
                    <tr>
                        <td style="width:130px"><strong>Nama</strong></td>
                        <td style="width:12px">:</td>
                        <td>{{ $employeeName }}</td>
                    </tr>
                    <tr>
                        <td><strong>NIP</strong></td>
                        <td>:</td>
                        <td>{{ $employeeNip ?: ($employeeName === '—' ? '-' : '-') }}</td>
                    </tr>
                    <tr>
                        <td><strong>Jabatan</strong></td>
                        <td>:</td>
                        <td>{{ $employeePosition ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td><strong>Divisi</strong></td>
                        <td>:</td>
                        <td>{{ $employeeDivision ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td><strong>Periode</strong></td>
                        <td>:</td>
                        <td>{{ $periodeLabel }}</td>
                    </tr>
                    <tr>
                        <td><strong>Tanggal Cetak</strong></td>
                        <td>:</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($printedAt)->translatedFormat('d F Y') }}</td>
                    </tr>
                </table>
            </div>

            <h2>TABEL RIWAYAT KINERJA</h2>
            <table class="summary-table">
                <thead>
                    <tr>
                        <th width="40">No</th>
                        <th width="90">Bulan</th>
                        <th width="70">Tahun</th>
                        <th width="90">Task</th>
                        <th width="90">Absensi</th>
                        <th width="90">Lembur</th>
                        <th width="110">Final Score</th>
                        <th width="110">Kategori</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse (($summaries ?? []) as $i => $row)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td>{{ data_get($row, 'periode_month', '—') }}</td>
                            <td>{{ data_get($row, 'periode_year', '—') }}</td>
                            <td class="text-right">{{ number_format((float) data_get($row, 'task_score', 0), 2, ',', '.') }}</td>
                            <td class="text-right">{{ number_format((float) data_get($row, 'attendance_score', 0), 2, ',', '.') }}</td>
                            <td class="text-right">{{ number_format((float) data_get($row, 'overtime_score', 0), 2, ',', '.') }}</td>
                            <td class="text-right font-bold">{{ number_format((float) data_get($row, 'final_score', 0), 2, ',', '.') }} %</td>
                            <td>{{ $category(data_get($row, 'final_score', 0)) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="empty-row">Tidak ada data untuk ditampilkan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="score-info">
            <h3>Keterangan Skor (opsional):</h3>
            <table class="score-table">
                <tr><td><strong>Sangat Baik</strong></td><td>90 - 100</td></tr>
                <tr><td><strong>Baik</strong></td><td>80 - 90</td></tr>
                <tr><td><strong>Cukup</strong></td><td>70 - 80</td></tr>
                <tr><td><strong>Buruk</strong></td><td>60 - 70</td></tr>
                <tr><td><strong>Sangat Buruk</strong></td><td>&lt; 60</td></tr>
            </table>
        </div>

        <div class="section">
            <h2>RINGKASAN</h2>
            <table class="summary-table" style="width: 60%; font-size: 11px">
                <tbody>
                    <tr>
                        <td class="text-left"><strong>Nilai Tertinggi</strong></td>
                        <td class="text-left">
                            {{ $maxRow ? (number_format((float) data_get($maxRow, 'final_score', 0), 2, ',', '.') . ' % (' . $periodeText($maxRow) . ')') : '-' }}
                        </td>
                    </tr>
                    <tr>
                        <td class="text-left"><strong>Nilai Terendah</strong></td>
                        <td class="text-left">
                            {{ $minRow ? (number_format((float) data_get($minRow, 'final_score', 0), 2, ',', '.') . ' % (' . $periodeText($minRow) . ')') : '-' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="footer">
            <div class="footer-info">
                <div class="footer-left">
                    <p>Tanggal cetak: {{ \Illuminate\Support\Carbon::parse($printedAt)->format('d-m-Y') }}</p>
                    <p>Waktu cetak: {{ \Illuminate\Support\Carbon::parse($printedAt)->format('H:i:s') }}</p>
                </div>
                <div class="footer-right">
                    <p><strong>CV MASCITRA TEKNOLOGI INDONESIA</strong></p>
                    <p>Karyawan</p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>

