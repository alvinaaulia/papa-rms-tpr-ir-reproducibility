<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Kinerja</title>
    @if (!empty($is_pdf) && !empty($inline_css))
        <style>{!! $inline_css !!}</style>
    @else
        <link rel="stylesheet" href="{{ asset('css/director/performance-report-pdf.css') }}">
    @endif
</head>
<body>
    @php
        $periodeMonth = $periode_month ?? request('periode_month');
        $periodeYear = $periode_year ?? request('periode_year');
        $idEmployee = $id_employee ?? request('id_employee');
        $search = $search ?? request('search');
        $printedAt = $printed_at ?? now();

        $titlePeriode = trim(collect([$periodeMonth, $periodeYear])->filter()->join(' '));
    @endphp

    <div class="container">
        <div class="header">
            <h1>LAPORAN KINERJA KARYAWAN</h1>
            <p class="header-subtitle">
                Rekap skor per bulan (task, absensi, lembur)
                @if ($titlePeriode !== '')
                    <span class="header-sep">•</span>
                    <span class="header-periode">Periode: {{ $titlePeriode }}</span>
                @endif
            </p>
        </div>

        <div class="section">
            <h2>Ringkasan Kinerja</h2>
            <table class="summary-table">
                <thead>
                    <tr>
                        <th width="40">No</th>
                        <th>Nama Karyawan</th>
                        <th width="90">Bulan</th>
                        <th width="70">Tahun</th>
                        <th width="110">Nilai Task</th>
                        <th width="120">Nilai Absensi</th>
                        <th width="110">Nilai Lembur</th>
                        <th width="110">Final Skor</th>
                    </tr>
                </thead>
                <tbody>
                    @if (!empty($is_pdf))
                        @forelse (($summaries ?? []) as $i => $row)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td class="text-left">{{ data_get($row, 'employee_name', '—') }}</td>
                                <td>{{ data_get($row, 'periode_month', '—') }}</td>
                                <td>{{ data_get($row, 'periode_year', '—') }}</td>
                                <td class="text-right">{{ rtrim(rtrim(number_format((float) data_get($row, 'task_score', 0), 2, ',', '.'), '0'), ',') }}</td>
                                <td class="text-right">{{ rtrim(rtrim(number_format((float) data_get($row, 'attendance_score', 0), 2, ',', '.'), '0'), ',') }}</td>
                                <td class="text-right">{{ rtrim(rtrim(number_format((float) data_get($row, 'overtime_score', 0), 2, ',', '.'), '0'), ',') }}</td>
                                <td class="text-right font-bold">{{ rtrim(rtrim(number_format((float) data_get($row, 'final_score', 0), 2, ',', '.'), '0'), ',') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="empty-row">Tidak ada data untuk ditampilkan.</td>
                            </tr>
                        @endforelse
                    @else
                        <tr class="perf-loading-row">
                            <td colspan="8" class="empty-row">Memuat data…</td>
                        </tr>
                    @endif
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

        <div class="footer">
            <div class="footer-info">
                <div class="footer-left">
                    @if (!empty($is_pdf))
                        <p>Tanggal cetak: {{ \Illuminate\Support\Carbon::parse($printedAt)->format('d-m-Y') }}</p>
                        <p>Waktu cetak: {{ \Illuminate\Support\Carbon::parse($printedAt)->format('H:i:s') }}</p>
                    @else
                        <p>Tanggal cetak: <span id="print-date">-</span></p>
                        <p>Waktu cetak: <span id="print-time">-</span></p>
                    @endif
                </div>
                <div class="footer-right">
                    <p><strong>CV MASCITRA TEKNOLOGI INDONESIA</strong></p>
                    <p>Direktur</p>
                </div>
            </div>
        </div>
    </div>

    @if (empty($is_pdf))
        <script>
            window.__PERF_PRINT_FILTERS__ = {
                periode_month: @json($periodeMonth),
                periode_year: @json($periodeYear),
                id_employee: @json($idEmployee),
                search: @json($search),
            };
        </script>
        <script src="{{ asset('js/auth-api.js') }}"></script>
        <script src="{{ asset('js/performance-report/director/performance-report-pdf.js') }}"></script>
    @endif
</body>
</html>
