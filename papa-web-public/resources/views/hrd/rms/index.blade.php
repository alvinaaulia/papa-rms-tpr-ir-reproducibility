@extends('layouts.app-hrd')

@section('title', 'Panduan RMS')

@php
    $steps = [
        [
            'number' => '1',
            'title' => 'Siapkan Komponen Gaji',
            'body' => 'Buat komponen yang akan menjadi hasil rule, misalnya potongan keterlambatan, tunjangan, bonus, atau pajak.',
            'icon' => 'fas fa-cubes',
            'primary' => ['label' => 'Komponen Gaji', 'route' => route('hrd.components')],
            'secondary' => ['label' => 'Tambah Komponen', 'route' => route('hrd.add-components')],
        ],
        [
            'number' => '2',
            'title' => 'Daftarkan Kunci Tarif',
            'body' => 'Pastikan nama variable tarif tersedia agar formula rule bisa memakai rate yang konsisten.',
            'icon' => 'fas fa-key',
            'primary' => ['label' => 'Katalog Kunci Tarif', 'route' => route('hrd.rate-key-catalog')],
        ],
        [
            'number' => '3',
            'title' => 'Isi Master Tarif',
            'body' => 'Masukkan nilai tarif, lalu ajukan approval agar tarif boleh dipakai dalam perhitungan payroll.',
            'icon' => 'fas fa-coins',
            'primary' => ['label' => 'Master Tarif', 'route' => route('hrd.rate-settings')],
            'secondary' => ['label' => 'Tambah Tarif', 'route' => route('hrd.rate-settings.create')],
        ],
        [
            'number' => '4',
            'title' => 'Atur Pajak',
            'body' => 'Siapkan aturan pajak, lalu ajukan approval agar pajak boleh dipakai dalam slip gaji.',
            'icon' => 'fas fa-receipt',
            'primary' => ['label' => 'Kelola Pajak', 'route' => route('hrd.tax')],
            'secondary' => ['label' => 'Tambah Pajak', 'route' => route('hrd.tax.create')],
        ],
        [
            'number' => '5',
            'title' => 'Buat dan Validasi Rule Gaji',
            'body' => 'Susun kondisi, formula, dan komponen target. Saat disimpan, sistem memvalidasi apakah rule sudah benar.',
            'icon' => 'fas fa-sitemap',
            'primary' => ['label' => 'Repositori Aturan', 'route' => route('hrd.rules')],
            'secondary' => ['label' => 'Buat Aturan', 'route' => route('hrd.rules.create')],
        ],
        [
            'number' => '6',
            'title' => 'Evaluasi dan Audit',
            'body' => 'Periksa hasil rule dan riwayat perubahan agar aturan mudah dipertanggungjawabkan.',
            'icon' => 'fas fa-chart-simple',
            'primary' => ['label' => 'Evaluasi Aturan', 'route' => route('hrd.rules.evaluation-report')],
            'secondary' => ['label' => 'Audit Trail', 'route' => route('hrd.audit-trail')],
        ],
    ];

    $variables = [
        'attendance.late_minutes' => 'total menit keterlambatan',
        'attendance.days_absent' => 'jumlah hari absen',
        'attendance.unpaid_leave_days' => 'jumlah cuti tanpa dibayar',
        'attendance.overtime_minutes' => 'total menit lembur',
        'employee.basic_salary' => 'gaji pokok karyawan',
        'rates.*' => 'nilai tarif aktif, misalnya rates.late_deduction_per_minute',
        'components.*' => 'nilai komponen gaji yang tersedia',
    ];

    $conceptSections = [
        [
            'icon' => 'fas fa-book-open',
            'title' => 'Apa itu RMS?',
            'body' => 'RMS atau Rule Management System adalah fitur untuk mengatur aturan gaji di dalam aplikasi. Aturan seperti potongan telat, tunjangan, bonus, lembur, pajak, dan komponen lain dibuat sebagai data yang bisa dikelola oleh HRD.',
        ],
        [
            'icon' => 'fas fa-lightbulb',
            'title' => 'Kegunaan untuk HRD',
            'body' => 'RMS membantu HRD menyusun aturan payroll secara lebih tertib. HRD bisa menyiapkan komponen, tarif, pajak, dan rule melalui halaman yang tersedia, lalu mengikuti alur approval sebelum aturan tersebut dipakai dalam slip gaji.',
        ],
        [
            'icon' => 'fas fa-shield-halved',
            'title' => 'Kontrol dan Persetujuan',
            'body' => 'RMS menjaga agar data yang memengaruhi gaji tidak langsung digunakan begitu saja. Master tarif, pajak, dan rule perlu divalidasi, diajukan, disetujui, diaktifkan, dan dicatat riwayatnya agar hasil payroll bisa dipertanggungjawabkan.',
        ],
    ];

    $businessFlow = [
        'HRD menyiapkan data dasar seperti komponen gaji, kunci tarif, master tarif, dan pajak.',
        'HRD membuat rule gaji berdasarkan kebutuhan perusahaan, misalnya potongan keterlambatan atau tunjangan tertentu.',
        'Aplikasi memeriksa data yang dimasukkan agar formatnya benar, lengkap, dan tidak memakai data yang belum tersedia.',
        'Master tarif, pajak, dan rule yang sudah siap diajukan ke Direktur untuk approval.',
        'Direktur memeriksa pengajuan. Jika disetujui, data bisa dilanjutkan. Jika ditolak, HRD memperbaikinya dulu.',
        'HRD mengaktifkan data yang sudah disetujui agar boleh digunakan saat proses payroll.',
        'Saat HRD membuat slip gaji, aplikasi memakai data yang sudah valid, approved, dan active untuk membantu membentuk rincian gaji.',
        'Setelah slip gaji terbentuk, HRD bisa mengecek hasilnya melalui evaluasi aturan dan audit trail.',
    ];

    $laravelBusinessControls = [
        'Halaman HRD menjadi tempat input dan pengelolaan data RMS.',
        'Hak akses memastikan fitur HRD dan approval Direktur tidak tertukar.',
        'Status data membantu user memahami posisi data, misalnya draft, menunggu approval, disetujui, ditolak, atau aktif.',
        'Data yang belum disetujui atau belum aktif tidak boleh memengaruhi perhitungan slip gaji.',
        'Audit trail menyimpan riwayat perubahan agar setiap keputusan bisa ditelusuri kembali.',
    ];

    $visualFlow = [
        [
            'number' => '1',
            'title' => 'Data Dasar',
            'body' => 'Komponen, kunci tarif, tarif, dan pajak disiapkan.',
            'icon' => 'fas fa-database',
            'cards' => [
                $steps[0],
                $steps[1],
                $steps[2],
                $steps[3],
            ],
            'details' => [
                'Buat komponen gaji yang akan menjadi tujuan hasil rule.',
                'Daftarkan kunci tarif agar nama variable rate konsisten.',
                'Isi master tarif dengan nilai yang akan dipakai formula.',
                'Siapkan pajak jika rule payroll membutuhkan perhitungan pajak.',
            ],
        ],
        [
            'number' => '2',
            'title' => 'Buat & Validasi Rule',
            'body' => 'HRD menyusun rule, lalu sistem langsung mengecek apakah rule sudah benar.',
            'icon' => 'fas fa-pen-ruler',
            'cards' => [
                $steps[4],
            ],
            'details' => [
                'Masuk ke Repositori Aturan dan pilih buat aturan.',
                'Tentukan kondisi, misalnya karyawan telat atau punya lembur.',
                'Pilih komponen gaji yang akan dihasilkan oleh rule.',
                'Tulis formula memakai variable yang tersedia, seperti attendance.*, rates.*, atau components.*.',
                'Sistem memastikan field yang dipakai dikenal oleh aplikasi.',
                'Sistem memastikan operator cocok dengan tipe data field.',
                'Sistem memastikan formula hanya memakai variable yang valid.',
                'Jika ada kesalahan, rule ditolak sebelum bisa dipakai payroll.',
            ],
        ],
        [
            'number' => '3',
            'title' => 'Approval',
            'body' => 'Master tarif, pajak, dan rule disetujui Direktur sebelum digunakan.',
            'icon' => 'fas fa-user-check',
            'cards' => [
                [
                    'number' => '3A',
                    'title' => 'Approval Master Tarif',
                    'body' => 'Master tarif yang berisi nilai rate diajukan ke Direktur agar nilainya diperiksa sebelum dipakai formula.',
                    'icon' => 'fas fa-coins',
                    'primary' => ['label' => 'Master Tarif', 'route' => route('hrd.rate-settings')],
                ],
                [
                    'number' => '3B',
                    'title' => 'Approval Pajak',
                    'body' => 'Aturan pajak diajukan ke Direktur agar perhitungan pajak yang masuk slip gaji sudah disetujui.',
                    'icon' => 'fas fa-receipt',
                    'primary' => ['label' => 'Kelola Pajak', 'route' => route('hrd.tax')],
                ],
                [
                    'number' => '3C',
                    'title' => 'Approval Rule Gaji',
                    'body' => 'Rule yang sudah valid diajukan ke Direktur agar perubahan aturan gaji diperiksa sebelum aktif.',
                    'icon' => 'fas fa-user-check',
                    'primary' => ['label' => 'Repositori Aturan', 'route' => route('hrd.rules')],
                ],
            ],
            'details' => [
                'HRD mengajukan master tarif agar nilai rate disetujui.',
                'HRD mengajukan pajak agar aturan pajak disetujui.',
                'HRD mengajukan rule yang sudah valid agar aturan gaji disetujui.',
                'Jika ditolak, HRD perlu memperbaiki data terkait terlebih dahulu.',
            ],
        ],
        [
            'number' => '4',
            'title' => 'Aktif',
            'body' => 'Rule, tarif, dan pajak yang aktif dipakai saat payroll dihitung.',
            'icon' => 'fas fa-toggle-on',
            'cards' => [
                [
                    'number' => '4',
                    'title' => 'Aktifkan Data Payroll',
                    'body' => 'Pastikan master tarif, pajak, dan rule yang sudah disetujui berada dalam status aktif agar bisa dipakai payroll.',
                    'icon' => 'fas fa-toggle-on',
                    'primary' => ['label' => 'Repositori Aturan', 'route' => route('hrd.rules')],
                ],
            ],
            'details' => [
                'HRD memastikan master tarif yang disetujui sudah aktif.',
                'HRD memastikan pajak yang disetujui sudah aktif.',
                'HRD mengaktifkan rule yang sudah disetujui.',
                'Data draft, nonaktif, atau belum disetujui tidak ikut menghitung slip gaji.',
            ],
        ],
        [
            'number' => '5',
            'title' => 'Slip Gaji',
            'body' => 'Hasil rule masuk ke rincian slip gaji dan bisa diaudit.',
            'icon' => 'fas fa-file-invoice-dollar',
            'cards' => [
                [
                    'number' => '5',
                    'title' => 'Buat Slip Gaji',
                    'body' => 'Saat slip gaji dibuat, sistem menjalankan rule aktif dan memasukkan hasilnya ke rincian gaji karyawan.',
                    'icon' => 'fas fa-file-invoice-dollar',
                    'primary' => ['label' => 'Slip Gaji', 'route' => route('hrd.payslip')],
                    'secondary' => ['label' => 'Buat Slip Gaji', 'route' => route('hrd.add-payslip')],
                ],
                $steps[5],
            ],
            'details' => [
                'Saat slip gaji dibuat, sistem mengambil facts payroll karyawan.',
                'Rule engine menjalankan rule aktif berdasarkan facts tersebut.',
                'Hasil rule menjadi komponen earning atau deduction di slip gaji.',
                'HRD bisa mengecek hasilnya lewat Evaluasi Aturan dan Audit Trail.',
            ],
        ],
    ];

@endphp

@push('style')
    <style>
        .rms-page .concept-lead {
            color: #4b5563;
            font-size: 16px;
            line-height: 1.7;
            margin-bottom: 18px;
        }

        .rms-page .concept-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }

        .rms-page .concept-panel {
            border: 1px solid #e9ecef;
            border-radius: 7px;
            background: #fff;
            padding: 16px;
            min-height: 190px;
        }

        .rms-page .concept-panel-icon {
            width: 40px;
            height: 40px;
            border-radius: 7px;
            background: #d61c4e;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 12px;
        }

        .rms-page .concept-panel-title {
            color: #1f2937;
            font-size: 17px;
            font-weight: 800;
            margin-bottom: 8px;
        }

        .rms-page .concept-panel-body {
            color: #4b5563;
            font-size: 15px;
            line-height: 1.65;
            margin: 0;
        }

        .rms-page .concept-flow-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }

        .rms-page .concept-flow {
            border: 1px solid #e9ecef;
            border-radius: 7px;
            background: #fff;
            padding: 16px;
        }

        .rms-page .concept-flow-title {
            color: #1f2937;
            font-size: 17px;
            font-weight: 800;
            margin-bottom: 12px;
        }

        .rms-page .concept-flow-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .rms-page .concept-flow-list li {
            display: flex;
            gap: 10px;
            color: #4b5563;
            font-size: 15px;
            line-height: 1.6;
        }

        .rms-page .concept-flow-number {
            min-width: 28px;
            height: 28px;
            border: 1px solid #e9ecef;
            border-radius: 7px;
            color: #d61c4e;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 800;
            flex: 0 0 auto;
        }

        .rms-page .concept-note {
            border-left: 4px solid #d61c4e;
            background: #fff8fa;
            color: #4b5563;
            font-size: 15px;
            line-height: 1.65;
            margin: 0;
            padding: 14px 16px;
        }

        .rms-page .step-icon {
            width: 22px;
            text-align: center;
        }

        .rms-page .step-list {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }

        .rms-page .step-column {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .rms-page .step-card {
            border: 1px solid #e9ecef;
            border-radius: 7px;
            background: #fff;
            padding: 16px;
            min-height: 190px;
            display: flex;
            flex-direction: column;
        }

        .rms-page .step-head {
            display: flex;
            gap: 12px;
            align-items: flex-start;
            margin-bottom: 10px;
        }

        .rms-page .step-number {
            min-width: 32px;
            height: 32px;
            border-radius: 7px;
            background: #d61c4e;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            padding: 0 8px;
        }

        .rms-page .step-title {
            color: #1f2937;
            font-size: 16px;
            font-weight: 800;
            margin-bottom: 4px;
        }

        .rms-page .step-body {
            color: #6b7280;
            line-height: 1.5;
            margin-bottom: 14px;
        }

        .rms-page .step-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: auto;
        }

        .rms-page .variable-table td {
            vertical-align: middle;
        }

        .rms-page .visual-flow {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            align-items: start;
            gap: 16px;
            position: relative;
        }

        .rms-page .visual-item {
            min-width: 0;
        }

        .rms-page .visual-step {
            border: 0;
            background: transparent;
            padding: 0;
            text-align: left;
            width: 100%;
            height: 100%;
            display: block;
            color: inherit;
            cursor: pointer;
        }

        .rms-page .visual-step-card {
            border: 1px solid #e9ecef;
            border-radius: 7px;
            background: #fff;
            padding: 14px;
            min-height: 172px;
            position: relative;
            display: block;
            height: 100%;
            box-sizing: border-box;
            transition: border-color .2s ease, box-shadow .2s ease;
        }

        .rms-page .visual-step-card::after {
            display: none;
        }

        .rms-page .visual-step:hover .visual-step-card,
        .rms-page .visual-step[aria-expanded="true"] .visual-step-card {
            border-color: #d61c4e;
            box-shadow: 0 8px 20px rgba(214, 28, 78, 0.10);
        }

        .rms-page .visual-icon {
            width: 42px;
            height: 42px;
            border-radius: 7px;
            background: #d61c4e;
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 10px;
            font-size: 16px;
        }

        .rms-page .visual-number {
            color: #d61c4e;
            display: block;
            font-size: 12px;
            font-weight: 800;
            text-transform: uppercase;
            margin-bottom: 4px;
        }

        .rms-page .visual-title {
            color: #1f2937;
            display: block;
            font-size: 16px;
            font-weight: 800;
            margin-bottom: 6px;
        }

        .rms-page .visual-body {
            color: #6b7280;
            display: block;
            font-size: 14px;
            line-height: 1.45;
            margin: 0;
        }

        .rms-page .visual-detail-stack {
            margin-top: -2px;
        }

        .rms-page .visual-detail {
            border: 1px solid #f1d5dd;
            border-radius: 7px;
            background: #fff8fa;
            margin-bottom: 16px;
            padding: 16px;
        }

        .rms-page .visual-detail-head {
            margin-bottom: 14px;
        }

        .rms-page .visual-detail-title {
            color: #1f2937;
            font-size: 18px;
            font-weight: 800;
            margin-bottom: 4px;
        }

        .rms-page .visual-detail-copy {
            color: #4b5563;
            font-size: 15px;
            line-height: 1.55;
            margin: 0;
        }

        .rms-page .visual-detail .step-card {
            background: #fff;
        }

        @media (max-width: 1200px) {
            .rms-page .concept-grid,
            .rms-page .concept-flow-grid {
                grid-template-columns: 1fr;
            }

            .rms-page .visual-flow {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 992px) {
            .rms-page .step-list,
            .rms-page .visual-flow {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .rms-page .visual-step-card::after {
                display: none;
            }
        }

        @media (max-width: 576px) {
            .rms-page .step-list,
            .rms-page .visual-flow {
                grid-template-columns: 1fr;
            }
        }
    </style>
@endpush

@section('main')
    <div class="main-content rms-page">
        <section class="section">
            <div class="section-header">
                <h1>Panduan RMS</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('hrd.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Panduan RMS</div>
                </div>
            </div>

            <div class="section-body">
                <div class="card">
                    <div class="card-header">
                        <h4>Tahapan Pembuatan Aturan</h4>
                    </div>
                    <div class="card-body">
                        <div class="visual-flow mb-4">
                            @foreach ($visualFlow as $item)
                                @php
                                    $collapseId = 'visualFlowDetail' . $item['number'];
                                @endphp
                                <button class="visual-step collapsed" type="button" data-toggle="collapse"
                                    data-target="#{{ $collapseId }}" aria-expanded="false"
                                    aria-controls="{{ $collapseId }}">
                                    <span class="visual-step-card">
                                        <span class="visual-icon">
                                            <i class="{{ $item['icon'] }}"></i>
                                        </span>
                                        <span class="visual-number">Tahap {{ $item['number'] }}</span>
                                        <span class="visual-title">{{ $item['title'] }}</span>
                                        <span class="visual-body">{{ $item['body'] }}</span>
                                    </span>
                                </button>
                            @endforeach
                        </div>

                        <div id="visualFlowDetails" class="visual-detail-stack">
                            @foreach ($visualFlow as $item)
                                @php
                                    $collapseId = 'visualFlowDetail' . $item['number'];
                                @endphp
                                <div id="{{ $collapseId }}" class="collapse" data-parent="#visualFlowDetails">
                                    <div class="visual-detail">
                                        <div class="visual-detail-head">
                                            <div class="visual-detail-title">
                                                Tahap {{ $item['number'] }}: {{ $item['title'] }}
                                            </div>
                                            <p class="visual-detail-copy">{{ $item['body'] }}</p>
                                        </div>
                                        <div class="step-list">
                                            @foreach ($item['cards'] as $step)
                                                <div class="step-card">
                                                    <div class="step-head">
                                                        <span class="step-number">{{ $step['number'] }}</span>
                                                        <div>
                                                            <div class="step-title">
                                                                <i class="{{ $step['icon'] }} step-icon"></i>
                                                                {{ $step['title'] }}
                                                            </div>
                                                            <div class="step-body">{{ $step['body'] }}</div>
                                                        </div>
                                                    </div>
                                                    <div class="step-actions">
                                                        <a href="{{ $step['primary']['route'] }}" class="btn btn-primary btn-sm">
                                                            {{ $step['primary']['label'] }}
                                                        </a>
                                                        @if (!empty($step['secondary']))
                                                            <a href="{{ $step['secondary']['route'] }}" class="btn btn-outline-primary btn-sm">
                                                                {{ $step['secondary']['label'] }}
                                                            </a>
                                                        @endif
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h4>Konsep dan Teori RMS</h4>
                    </div>
                    <div class="card-body">
                        <p class="concept-lead">
                            RMS membantu HRD mengatur aturan payroll melalui aplikasi Laravel dengan alur yang jelas. Tujuannya agar data yang memengaruhi gaji tidak langsung dipakai begitu saja, tetapi disiapkan, dicek, disetujui, diaktifkan, lalu digunakan saat slip gaji dibuat.
                        </p>

                        <div class="concept-grid">
                            @foreach ($conceptSections as $section)
                                <div class="concept-panel">
                                    <div class="concept-panel-icon">
                                        <i class="{{ $section['icon'] }}"></i>
                                    </div>
                                    <div class="concept-panel-title">{{ $section['title'] }}</div>
                                    <p class="concept-panel-body">{{ $section['body'] }}</p>
                                </div>
                            @endforeach
                        </div>

                        <div class="concept-flow-grid">
                            <div class="concept-flow">
                                <div class="concept-flow-title">Alur Bisnis RMS di Aplikasi</div>
                                <ol class="concept-flow-list">
                                    @foreach ($businessFlow as $item)
                                        <li>
                                            <span class="concept-flow-number">{{ $loop->iteration }}</span>
                                            <span>{{ $item }}</span>
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                            <div class="concept-flow">
                                <div class="concept-flow-title">Yang Dijaga oleh Laravel</div>
                                <ol class="concept-flow-list">
                                    @foreach ($laravelBusinessControls as $item)
                                        <li>
                                            <span class="concept-flow-number">{{ $loop->iteration }}</span>
                                            <span>{{ $item }}</span>
                                        </li>
                                    @endforeach
                                </ol>
                            </div>
                        </div>

                        <p class="concept-note">
                            Sederhananya, Laravel menjadi tempat alur bisnis RMS berjalan: HRD mengelola data, Direktur memberi persetujuan, sistem menjaga status dan hak akses, lalu hanya data yang sudah benar dan aktif yang boleh memengaruhi slip gaji.
                        </p>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
