<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Evaluasi Aturan Penggajian</title>
</head>
<body>
    <table border="0" cellspacing="0" cellpadding="2">
        <tr>
            <td><strong>LAPORAN EVALUASI ATURAN PENGGAJIAN</strong></td>
        </tr>
    </table>

    <br>

    <table border="1" cellspacing="0" cellpadding="4">
        <tr>
            <th colspan="2" align="left">Informasi Laporan</th>
        </tr>
        <tr>
            <td>Periode (hari)</td>
            <td>{{ $summary['window_days'] }}</td>
        </tr>
        <tr>
            <td>Mulai Periode</td>
            <td>{{ $summary['window_start'] }}</td>
        </tr>
        <tr>
            <td>Tanggal Cetak</td>
            <td>{{ $generatedAt }}</td>
        </tr>
    </table>

    <br>

    <table border="1" cellspacing="0" cellpadding="4">
        <thead>
            <tr>
                <th colspan="4" align="left">Ringkasan Evaluasi</th>
            </tr>
            <tr>
                <th>Indikator</th>
                <th>Nilai</th>
                <th>Indikator</th>
                <th>Nilai</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Total Aturan</td>
                <td>{{ $summary['total_rules'] }}</td>
                <td>Versi Aktif</td>
                <td>{{ $summary['active_versions'] }}</td>
            </tr>
            <tr>
                <td>Rule Executable</td>
                <td>{{ $summary['executable_active_rules'] }}</td>
                <td>Blocked Rules</td>
                <td>{{ $summary['blocked_active_rules'] }}</td>
            </tr>
            <tr>
                <td>Rule Dipakai Slip</td>
                <td>{{ $summary['active_rules_used_in_payslip'] }}</td>
                <td>Rate Dependency Hilang</td>
                <td>{{ $summary['active_rules_with_missing_rate_dependency'] }}</td>
            </tr>
            <tr>
                <td>Pending Approval</td>
                <td>{{ $summary['pending_approvals'] }}</td>
                <td>Draft Lebih dari 7 Hari</td>
                <td>{{ $summary['stale_drafts'] }}</td>
            </tr>
            <tr>
                <td>Slip Tanpa Engine</td>
                <td>
                    {{ $summary['payslips_without_rule_engine_result'] }}<br>
                    <small>{{ $summary['rule_engine_server_label'] }}</small>
                </td>
                <td>Slip Pakai Rule</td>
                <td>{{ $summary['payslips_with_rule_components'] }}</td>
            </tr>
        </tbody>
    </table>

    <br>

    <table border="1" cellspacing="0" cellpadding="4">
        <thead>
            <tr>
                <th colspan="4" align="left">Kesimpulan Evaluasi</th>
            </tr>
            <tr>
                <th>Area</th>
                <th>Status</th>
                <th>Temuan</th>
                <th>Rekomendasi</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($conclusions as $conclusion)
                <tr>
                    <td>{{ $conclusion['area'] }}</td>
                    <td>{{ $conclusion['status'] }}</td>
                    <td>{{ $conclusion['detail'] }}</td>
                    <td>{{ $conclusion['recommendation'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4">Belum ada kesimpulan evaluasi.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <br>

    <table border="1" cellspacing="0" cellpadding="4">
        <thead>
            <tr>
                <th colspan="12" align="left">Detail Evaluasi Per Aturan</th>
            </tr>
            <tr>
                <th>Nama Aturan</th>
                <th>Versi Terbaru</th>
                <th>Status</th>
                <th>Approval</th>
                <th>Action Code</th>
                <th>Prioritas</th>
                <th>Urutan Eksekusi</th>
                <th>Status Komponen</th>
                <th>Dipakai di Slip</th>
                <th>Total Versi</th>
                <th>Risk</th>
                <th>Tindak Lanjut</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="12">Tidak ada data evaluasi.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
