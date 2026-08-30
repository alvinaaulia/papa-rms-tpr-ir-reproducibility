<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Rekap Absensi - {{ data_get($employee, 'name', 'Karyawan') }}</title>
    @if (!empty($is_pdf) && !empty($inline_css))
        <style>{!! $inline_css !!}</style>
    @else
        <link rel="stylesheet" href="{{ asset('css/pdf-presence.css') }}">
    @endif
</head>

<body>
    @php
        $emp = $employee ?? [];
        $records = collect($records ?? []);
        $summary = $summary ?? [];
        $bulanLabel = $bulan ?? '';
        $tahunLabel = (int) ($tahun ?? now()->format('Y'));
        $periodStart = data_get($period, 'start_date');
        $periodEnd = data_get($period, 'end_date');
        $printedAt = $printed_at ?? now();

        $monthNames = [
            'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        $monthNum = array_search($bulanLabel, $monthNames, true);
        $monthNum = $monthNum !== false ? $monthNum + 1 : (int) now()->month;

        $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $presenceByDate = $records->keyBy('date');
        $daysInMonth = \Carbon\Carbon::createFromDate($tahunLabel, $monthNum, 1)->daysInMonth;

        $totalHadir = 0;
        $totalTidakHadir = 0;
        $totalLibur = 0;
    @endphp

    <div class="main-content">
        <section class="section">
            <div class="section-body">
                <div class="container">
                    <div class="row">
                        <div class="col-12">
                            <div class="presence-container">
                                <div class="presence-header">
                                    <h1 class="company-name">REKAP ABSENSI</h1>
                                    <h3 class="company-subtitle">Mascitra.com</h3>
                                    <p class="company-address">
                                        Tegal Besar Permai 1, Blk. AB No. 9, Kec. Kaliwates, Kabupaten Jember, Jawa Timur 68132
                                    </p>
                                </div>

                                <div class="student-info-aligned">
                                    <div class="info-item-aligned">
                                        <span class="info-label-aligned">Nama</span>
                                        <span class="info-separator-aligned">:</span>
                                        <span class="info-value-aligned">{{ data_get($emp, 'name', '-') }}</span>
                                    </div>
                                    <div class="info-item-aligned">
                                        <span class="info-label-aligned">NIP/NIK</span>
                                        <span class="info-separator-aligned">:</span>
                                        <span class="info-value-aligned">{{ data_get($emp, 'nip', '-') }}</span>
                                    </div>
                                    <div class="info-item-aligned">
                                        <span class="info-label-aligned">Jabatan/Divisi</span>
                                        <span class="info-separator-aligned">:</span>
                                        <span class="info-value-aligned">{{ data_get($emp, 'position', '-') }}</span>
                                    </div>
                                    <div class="info-item-aligned">
                                        <span class="info-label-aligned">Periode Laporan</span>
                                        <span class="info-separator-aligned">:</span>
                                        <span class="info-value-aligned">
                                            {{ $bulanLabel }} {{ $tahunLabel }}
                                            @if ($periodStart && $periodEnd)
                                                ({{ $periodStart }} s.d {{ $periodEnd }})
                                            @endif
                                        </span>
                                    </div>
                                </div>

                                <div class="divider-line"></div>

                                <div class="month-section">
                                    <h3 class="month-title">Bulan : {{ $bulanLabel }} {{ $tahunLabel }}</h3>
                                </div>

                                <div class="table-responsive">
                                    <table class="presence-table">
                                        <thead style="background-color: #D51C48 !important; color: white !important; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                                            <tr>
                                                <th>Tanggal</th>
                                                <th>Hari</th>
                                                <th>Jam Masuk</th>
                                                <th>Jam Pulang</th>
                                                <th>Jumlah Jam</th>
                                                <th>Kehadiran</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @for ($i = 1; $i <= $daysInMonth; $i++)
                                                @php
                                                    $date = \Carbon\Carbon::createFromDate($tahunLabel, $monthNum, $i);
                                                    $dateStr = $date->format('Y-m-d');
                                                    $dayIndex = $date->dayOfWeek;
                                                    $isWeekend = $dayIndex === 0 || $dayIndex === 6;
                                                    $record = $presenceByDate->get($dateStr);
                                                    $hasCheckIn = $record && !empty($record['check_in']);
                                                    $statusLabel = data_get($record, 'status', '');

                                                    if ($isWeekend) {
                                                        $totalLibur++;
                                                    } elseif ($hasCheckIn) {
                                                        $totalHadir++;
                                                    } else {
                                                        $totalTidakHadir++;
                                                    }
                                                @endphp
                                                <tr>
                                                    <td>{{ $i }}</td>
                                                    <td>{{ $days[$dayIndex] }}</td>
                                                    <td>
                                                        @if ($isWeekend)
                                                            <em>Libur</em>
                                                        @elseif ($hasCheckIn)
                                                            {{ $record['check_in'] }}
                                                        @else
                                                            -
                                                        @endif
                                                    </td>
                                                    <td class="{{ !$hasCheckIn && !$isWeekend ? 'status-notyet' : '' }}">
                                                        @if ($isWeekend)
                                                            <em>Libur</em>
                                                        @elseif (!empty($record['check_out']))
                                                            {{ $record['check_out'] }}
                                                        @elseif ($hasCheckIn)
                                                            Belum Absen Pulang
                                                        @else
                                                            -
                                                        @endif
                                                    </td>
                                                    <td>
                                                        @if ($isWeekend)
                                                            <em>Libur</em>
                                                        @elseif (!empty($record['total_hours']) && $record['total_hours'] !== '-')
                                                            {{ $record['total_hours'] }}
                                                        @else
                                                            -
                                                        @endif
                                                    </td>
                                                    <td class="presence-status">
                                                        @if ($isWeekend)
                                                            <span style="color: #6c757d;">Libur</span>
                                                        @elseif ($hasCheckIn)
                                                            <span style="color: #28a745;">{{ $statusLabel ?: 'Hadir' }}</span>
                                                        @else
                                                            <span style="color: #dc3545;">Tidak Hadir</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endfor
                                        </tbody>
                                    </table>
                                </div>

                                <table style="width: 100%">
                                    <tr>
                                        <td style="width: 30%;">
                                            <div class="summary-section">
                                                <table class="summary-table">
                                                    <tbody>
                                                        <tr style="background-color: #D51C48 !important; color: white !important; -webkit-print-color-adjust: exact; print-color-adjust: exact;">
                                                            <td><strong>Kehadiran</strong></td>
                                                            <td><strong>Jumlah</strong></td>
                                                        </tr>
                                                        <tr>
                                                            <td>Hadir</td>
                                                            <td>{{ data_get($summary, 'days_present', $totalHadir) }}</td>
                                                        </tr>
                                                        <tr>
                                                            <td>Tidak Hadir</td>
                                                            <td>{{ $totalTidakHadir }}</td>
                                                        </tr>
                                                        <tr>
                                                            <td>Hari Libur</td>
                                                            <td>{{ $totalLibur }}</td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </td>
                                        <td style="width: 40%;"></td>
                                        <td style="width: 30%;">
                                            <div class="signature-section">
                                                <p>Jember, {{ $printedAt->translatedFormat('d F Y') }}</p>
                                                <p>Hormat Kami,</p>
                                                <br><br><br>
                                                <p><strong>{{ data_get($emp, 'name', '-') }}</strong></p>
                                            </div>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</body>

</html>
