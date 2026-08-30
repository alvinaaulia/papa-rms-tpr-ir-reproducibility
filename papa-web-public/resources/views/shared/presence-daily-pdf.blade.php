<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Absensi - {{ data_get($employee, 'name', '-') }}</title>
    @if (!empty($is_pdf) && !empty($inline_css))
        <style>{!! $inline_css !!}</style>
    @else
        <link rel="stylesheet" href="{{ asset('css/pdf-presence.css') }}">
    @endif
</head>
<body>
    @php
        $emp = $employee ?? [];
        $records = $records ?? [];
        $summary = $summary ?? [];
        $bulanLabel = $bulan ?? '';
        $tahunLabel = $tahun ?? now()->format('Y');
        $periodStart = data_get($period, 'start_date', '-');
        $periodEnd = data_get($period, 'end_date', '-');
        $printedAt = $printed_at ?? now();
    @endphp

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
                <span class="info-value-aligned">{{ $bulanLabel }} {{ $tahunLabel }} ({{ $periodStart }} s.d {{ $periodEnd }})</span>
            </div>
        </div>

        <div class="divider-line"></div>

        <div class="table-responsive">
            <table class="presence-table">
                <thead style="background-color: #D51C48; color: white;">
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
                    @forelse ($records as $row)
                        <tr>
                            <td>{{ data_get($row, 'date', '-') }}</td>
                            <td>{{ data_get($row, 'day_name', '-') }}</td>
                            <td>{{ data_get($row, 'check_in', '-') ?: '-' }}</td>
                            <td>{{ data_get($row, 'check_out', '-') ?: '-' }}</td>
                            <td>{{ data_get($row, 'total_hours', '-') }}</td>
                            <td class="presence-status">{{ data_get($row, 'status', '-') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center">Tidak ada data absensi.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <table style="width: 100%; margin-top: 24px;">
            <tr>
                <td style="width: 40%;">
                    <div class="summary-section">
                        <table class="summary-table">
                            <tbody>
                                <tr style="background-color: #D51C48; color: white;">
                                    <td><strong>Ringkasan</strong></td>
                                    <td><strong>Jumlah</strong></td>
                                </tr>
                                <tr>
                                    <td>Total Hari Tercatat</td>
                                    <td>{{ data_get($summary, 'total_days_recorded', 0) }}</td>
                                </tr>
                                <tr>
                                    <td>Hadir</td>
                                    <td>{{ data_get($summary, 'days_present', 0) }}</td>
                                </tr>
                                <tr>
                                    <td>Lengkap (Masuk & Pulang)</td>
                                    <td>{{ data_get($summary, 'days_complete', 0) }}</td>
                                </tr>
                                <tr>
                                    <td>Total Jam</td>
                                    <td>{{ data_get($summary, 'total_hours_minutes', '-') }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </td>
            </tr>
        </table>

        <div class="signature-section">
            <p>Jember, {{ $printedAt->translatedFormat('d F Y') }}</p>
            <p>Hormat Kami,</p>
            <br><br><br>
            <p><strong>Mascitra.com</strong></p>
        </div>
    </div>
</body>
</html>
