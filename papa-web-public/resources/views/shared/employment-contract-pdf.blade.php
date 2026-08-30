<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Perjanjian Kerja - {{ $contract_number ?? '' }}</title>
    @if (!empty($is_pdf) && !empty($inline_css))
        <style>{!! $inline_css !!}</style>
    @else
        <link rel="stylesheet" href="{{ asset('css/hrd/pdf-employment-contract.css') }}">
    @endif
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="logo-container">
                <div class="logo-circle">C</div>
                <div class="logo-text">
                    <div class="logo-mascitra">MASCITRA.COM</div>
                    <div class="logo-konsultan">KONSULTAN IT</div>
                </div>
            </div>
        </div>

        <div class="document-title">SURAT PERJANJIAN KERJA</div>
        <div class="document-number">NO. {{ $contract_number ?? '-' }}</div>

        <div class="document-content">
            <div class="document-section">
                Surat Perjanjian Kerja ini dibuat di Jember, pada tanggal <strong>{{ $contract_date ?? '-' }}</strong>, oleh dan antara:
            </div>

            <div class="party-info">
                <div class="party-title">
                    <ol type="I">
                        <li><strong>MASCITRA.COM KONSULTAN IT</strong>, perseroan komanditer yang berkedudukan di Jember, beralamat di Perumahan Tegal Besar Permai 1 Blok AB No. 9, Jember, Jawa Timur, selanjutnya disebut "<strong>PERUSAHAAN</strong>"; dan</li>
                        <li>Nama Lengkap : <strong>{{ $employee_name ?? '-' }}</strong></li>
                        <div class="party-details">
                            Nomor KTP/NIK : {{ $nik ?? '-' }}<br>
                            Jenis Kelamin : {{ $gender ?? '-' }}<br>
                            Tempat/Tgl Lahir : {{ $birth_place ?? '-' }}, {{ $birth_date ?? '-' }}<br>
                            Alamat : {{ $address ?? '-' }}<br>
                            dalam hal ini bertindak untuk dan atas nama diri sendiri yang selanjutnya disebut <strong>KARYAWAN</strong>.
                        </div>
                    </ol>
                </div>
            </div>

            <div class="document-section">
                Bahwa KARYAWAN berkeinginan untuk bekerja pada PERUSAHAAN dan PERUSAHAAN telah bersedia untuk menerima KARYAWAN sebagai pegawai/pekerja dengan syarat dan ketentuan sebagai berikut:
            </div>

            <div class="document-section">
                <div class="section-title">PASAL 1 - KETENTUAN KHUSUS</div>
                <ol>
                    <li>Status : Karyawan Kontrak</li>
                    <li>Jabatan : {{ $position ?? 'Karyawan' }}</li>
                    <li>Tempat Pekerjaan : Jember</li>
                    <li>Jangka Waktu : Dimulai sejak {{ $start_contract ?? '-' }}</li>
                    <li>Jatah Cuti : {{ $leave_stock ?? 0 }} hari</li>
                </ol>
                <div><strong>Masa Kontrak:</strong></div>
                <div>Dari tanggal {{ $start_contract ?? '-' }} sampai dengan {{ $end_contract ?? '-' }}.</div>
            </div>

            <div class="document-section">
                <div class="section-title">PASAL 2 - KEPEGAWAIAN</div>
                <ol>
                    <li>Dalam Masa Kontrak, PERUSAHAAN akan melakukan evaluasi terhadap KARYAWAN yang mencakup kinerja, kemampuan, pengetahuan, dan kepribadian KARYAWAN.</li>
                    <li>Masa Kontrak ditetapkan sesuai periode pada Pasal 1. Gaji dibayarkan secara bulanan sesuai ketentuan perusahaan.</li>
                    <li>KARYAWAN wajib mematuhi peraturan dan tata tertib yang berlaku di PERUSAHAAN.</li>
                </ol>
            </div>

            <div class="document-section">
                <div class="section-title">PASAL 3 - PENUTUP</div>
                <p>Surat Perjanjian Kerja ini dibuat dan ditandatangani oleh kedua belah pihak dalam keadaan sadar dan tanpa paksaan.</p>
                <p>Status kontrak saat ini: <strong>{{ strtoupper($status ?? 'process') }}</strong></p>
            </div>
        </div>

        <div class="signature-section" style="margin-top: 48px;">
            <table style="width: 100%;">
                <tr>
                    <td style="width: 50%; text-align: center;">
                        <p>PERUSAHAAN</p>
                        <br><br><br>
                        <p><strong>MASCITRA.COM</strong></p>
                    </td>
                    <td style="width: 50%; text-align: center;">
                        <p>KARYAWAN</p>
                        <br><br><br>
                        <p><strong>{{ $employee_name ?? '-' }}</strong></p>
                    </td>
                </tr>
            </table>
            <p style="text-align: right; margin-top: 24px;">Jember, {{ $printed_at ?? now()->translatedFormat('d F Y') }}</p>
        </div>
    </div>
</body>
</html>
