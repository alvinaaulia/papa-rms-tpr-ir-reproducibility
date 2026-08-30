@extends('layouts.app-hrd')

@section('title', 'Aturan Gaji')
@section('disableNiceScroll', true)

@php
    $components =
        $components ?? \App\Models\Rules\SalaryComponent::where('is_active', true)->orderBy('component_code')->get();
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/repository/add-rules.css') }}?v={{ filemtime(public_path('css/payroll/rules/repository/add-rules.css')) }}">
@endpush

@push('customStyle')
    <style>
        .main-navbar,
        .navbar-bg {
            animation: none !important;
            transition: none !important;
        }

        .add-rule-page {
            min-height: auto !important;
            padding-bottom: 0 !important;
            overflow: visible !important;
        }

        .add-rule-page .section,
        .add-rule-page .section-body {
            margin-bottom: 0 !important;
            padding-bottom: 0 !important;
            overflow: visible !important;
        }

        .add-rule-page .add-rule-credit {
            border-top: 1px solid #e3eaef;
            color: #98a6ad;
            font-size: 11px;
            line-height: 1.45;
            margin-bottom: 0;
            margin-top: 10px;
            padding: 10px 0 12px;
            text-align: center;
        }

        .add-rule-page + .main-footer {
            display: none !important;
        }

        .disable-nicescroll-page .nicescroll-rails,
        .disable-nicescroll-page [id^="ascrail"],
        .nicescroll-rails,
        [id^="ascrail"] {
            display: none !important;
            opacity: 0 !important;
            pointer-events: none !important;
            width: 0 !important;
            height: 0 !important;
        }

        .disable-nicescroll-page {
            box-sizing: border-box !important;
            height: 100vh !important;
            max-width: 100vw !important;
            overflow-x: hidden !important;
            overflow-y: auto !important;
            width: 100% !important;
        }

        html:has(.add-rule-page) {
            height: 100% !important;
            overflow: hidden !important;
        }

        .disable-nicescroll-page #app,
        .disable-nicescroll-page .main-wrapper,
        .disable-nicescroll-page .main-content,
        .disable-nicescroll-page .section,
        .disable-nicescroll-page .section-body {
            height: auto !important;
            max-height: none !important;
            overflow: visible !important;
        }

        .disable-nicescroll-page .main-content.add-rule-page {
            box-sizing: border-box !important;
            max-width: 100% !important;
            min-height: 0 !important;
            width: auto !important;
        }

        body:has(.add-rule-page),
        body:has(.add-rule-page) #app,
        body:has(.add-rule-page) .main-wrapper {
            overflow-x: hidden !important;
        }

        .disable-nicescroll-page:not(.sidebar-mini) .main-sidebar {
            height: 100vh !important;
            max-height: 100vh !important;
            overflow-x: hidden !important;
            overflow-y: auto !important;
            overscroll-behavior: contain;
            scrollbar-color: rgba(156, 163, 175, .38) transparent;
            scrollbar-width: thin;
            -webkit-overflow-scrolling: touch;
        }

        .disable-nicescroll-page:not(.sidebar-mini) .main-sidebar::-webkit-scrollbar {
            width: 4px;
        }

        .disable-nicescroll-page:not(.sidebar-mini) .main-sidebar::-webkit-scrollbar-track {
            background: transparent;
        }

        .disable-nicescroll-page:not(.sidebar-mini) .main-sidebar::-webkit-scrollbar-thumb {
            background: rgba(156, 163, 175, .32);
            border-radius: 999px;
        }

        .disable-nicescroll-page:not(.sidebar-mini) .main-sidebar::-webkit-scrollbar-thumb:hover {
            background: rgba(107, 114, 128, .48);
        }

        .disable-nicescroll-page:not(.sidebar-mini) .main-sidebar #sidebar-wrapper {
            min-height: 100% !important;
            padding-bottom: 24px !important;
        }

        .disable-nicescroll-page.sidebar-mini .main-sidebar {
            height: auto !important;
            max-height: none !important;
            overflow: visible !important;
        }
    </style>
@endpush

@section('main')
    <div class="main-content add-rule-page">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1 class="mb-0">Tambah Aturan Baru</h1>
                    <div class="text-muted">
                        Formulir Tambah Aturan Baru
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center" style="gap:8px;">
                    <a href="{{ route('hrd.rules') }}" class="btn btn-light">
                        <i class="fas fa-arrow-left mr-1"></i> Kembali
                    </a>
                </div>
            </div>

            <div class="section-body">
                <div class="rule-wizard-layout">
                    <aside class="rule-stage-card" aria-label="Tahapan tambah aturan">
                        <button type="button" class="rule-stage-item is-active" data-rule-step="1">
                            <span class="rule-stage-number">1</span>
                            <span>
                                <span class="rule-stage-title">Informasi Aturan</span>
                                <span class="rule-stage-caption">Data dasar aturan dan komponen aktif.</span>
                            </span>
                        </button>
                        <div class="rule-stage-help is-active is-open" data-rule-help="1">
                            <button type="button" class="rule-stage-help-toggle" data-rule-help-toggle="1"
                                aria-expanded="true">
                                <span>Cara mengisi formulir</span>
                                <i class="fas fa-chevron-down"></i>
                            </button>
                            <div class="rule-stage-help-body">
                                <ol>
                                    <li>Isi nama aturan dengan nama yang mudah dikenali.</li>
                                    <li>Tulis deskripsi singkat agar tujuan aturan mudah dipahami.</li>
                                    <li>Pilih prioritas eksekusi sesuai kebutuhan.</li>
                                    <li>Isi tanggal berlaku, lalu tentukan apakah aturan memiliki tanggal berakhir.</li>
                                </ol>
                            </div>
                        </div>

                        <button type="button" class="rule-stage-item" data-rule-step="2">
                            <span class="rule-stage-number">2</span>
                            <span>
                                <span class="rule-stage-title">Pembuatan Kondisi dan Aksi</span>
                                <span class="rule-stage-caption">Tentukan target, kondisi, dan rumus.</span>
                            </span>
                        </button>
                        <div class="rule-stage-help" data-rule-help="2">
                            <button type="button" class="rule-stage-help-toggle" data-rule-help-toggle="2"
                                aria-expanded="false">
                                <span>Cara mengisi formulir</span>
                                <i class="fas fa-chevron-down"></i>
                            </button>
                            <div class="rule-stage-help-body">
                                <ol>
                                    <li>Pilih komponen target yang akan dihasilkan aturan.</li>
                                    <li>Tambahkan kondisi pada bagian JIKA, misalnya menit telat lebih dari 0.</li>
                                    <li>Susun aksi pada bagian MAKA dengan memilih variabel, operasi, dan angka.</li>
                                </ol>
                            </div>
                        </div>

                        <button type="button" class="rule-stage-item" data-rule-step="3">
                            <span class="rule-stage-number">3</span>
                            <span>
                                <span class="rule-stage-title">Validasi dan Simulasi</span>
                                <span class="rule-stage-caption">Baca rangkuman, cek fakta, lalu uji aturan.</span>
                            </span>
                        </button>
                        <div class="rule-stage-help" data-rule-help="3">
                            <button type="button" class="rule-stage-help-toggle" data-rule-help-toggle="3"
                                aria-expanded="false">
                                <span>Cara mengisi formulir</span>
                                <i class="fas fa-chevron-down"></i>
                            </button>
                            <div class="rule-stage-help-body">
                                <ol>
                                    <li>Baca rangkuman aturan dalam bahasa sederhana.</li>
                                    <li>Periksa pratinjau rumus dan validasi bisnis penggajian.</li>
                                    <li>Jalankan simulasi untuk melihat contoh karyawan dan fakta yang dipakai.</li>
                                    <li>Jika hasilnya sudah sesuai, simpan dan ajukan aturan untuk persetujuan.</li>
                                </ol>
                            </div>
                        </div>
                    </aside>

                    <div class="rule-form-card">
                        <div class="rule-form-body">
                            <div class="rule-step-panel is-active" data-rule-panel="1">
                                @include('rules.repository.partials.left-panel')
                            </div>

                            <div class="rule-step-panel" data-rule-panel="2">
                                @include('rules.repository.partials.center-panel', [
                                    'components' => $components,
                                    'showRuleTemplate' => false,
                                ])
                            </div>

                            <div class="rule-step-panel" data-rule-panel="3">
                                @include('rules.repository.partials.right-panel')
                            </div>
                        </div>

                        <div class="rule-wizard-actions">
                            <button type="button" id="ruleWizardPrev" class="btn btn-light d-none">
                                <i class="fas fa-arrow-left mr-1"></i> Sebelumnya
                            </button>
                            <button type="button" id="ruleWizardNext" class="btn btn-primary">
                                Selanjutnya <i class="fas fa-arrow-right ml-1"></i>
                            </button>
                            <button id="btnSaveRule" class="btn btn-primary d-none">
                                <i class="fas fa-paper-plane"></i> Simpan & Ajukan Persetujuan
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <div class="add-rule-credit">
            &copy; Jurusan Bisnis dan Informatika, Politeknik Negeri Banyuwangi. <br>
            Aplikasi ini dikembangkan sebagai hasil Tugas Akhir mahasiswa di bawah bimbingan dosen Jurusan Bisnis dan Informatika.
        </div>
    </div>
@endsection

@push('scripts')
    <script type="application/json" id="payroll-add-rule-config">
        {!! json_encode([
            'rulesIndexUrl' => route('hrd.rules'),
            'storeUrl' => '/api/hrd/rules',
            'simulateUrl' => '/api/hrd/rules/simulate',
            'availableRateKeys' => $availableRateKeys ?? [],
            'availableRateOptions' => $availableRateOptions ?? [],
            'conditionValueOptions' => $conditionValueOptions ?? [],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <script src="{{ asset('js/payroll/rules/repository/rule-guidance.js') }}?v={{ filemtime(public_path('js/payroll/rules/repository/rule-guidance.js')) }}"></script>
    <script src="{{ asset('js/payroll/rules/repository/rule-builder-core.js') }}?v={{ filemtime(public_path('js/payroll/rules/repository/rule-builder-core.js')) }}"></script>
    <script src="{{ asset('js/payroll/rules/repository/add-rules.js') }}?v={{ filemtime(public_path('js/payroll/rules/repository/add-rules.js')) }}"></script>
@endpush

@push('pageScripts')
    <script>
        (function() {
            const normalizePageScroll = function() {
                document.documentElement.style.setProperty('height', '100%', 'important');
                document.documentElement.style.setProperty('overflow', 'hidden', 'important');
                document.body.style.setProperty('height', '100vh', 'important');
                document.body.style.setProperty('overflow-y', 'auto', 'important');
                document.body.style.setProperty('overflow-x', 'hidden', 'important');

                [
                    '#app',
                    '.main-wrapper',
                    '.main-content.add-rule-page',
                    '.add-rule-page .section',
                    '.add-rule-page .section-body',
                ].forEach(function(selector) {
                    document.querySelectorAll(selector).forEach(function(element) {
                        element.style.setProperty('height', 'auto', 'important');
                        element.style.setProperty('max-height', 'none', 'important');
                        element.style.setProperty('overflow', 'visible', 'important');
                    });
                });

                document.querySelectorAll('.nicescroll-rails, [id^="ascrail"]').forEach(function(rail) {
                    rail.remove();
                });
            };

            const normalizeSidebarScroll = function() {
                const sidebar = document.querySelector('.main-sidebar');

                if (!sidebar) {
                    return;
                }

                if (document.body.classList.contains('sidebar-mini')) {
                    sidebar.style.setProperty('height', 'auto', 'important');
                    sidebar.style.setProperty('max-height', 'none', 'important');
                    sidebar.style.setProperty('overflow', 'visible', 'important');
                    return;
                }

                sidebar.style.setProperty('height', '100vh', 'important');
                sidebar.style.setProperty('max-height', '100vh', 'important');
                sidebar.style.setProperty('overflow-x', 'hidden', 'important');
                sidebar.style.setProperty('overflow-y', 'auto', 'important');
            };

            const getBodyScrollTop = function() {
                return document.body?.scrollTop || 0;
            };

            const syncNavbarWithScroll = function() {
                const navbar = document.querySelector('.main-navbar');
                const navbarBg = document.querySelector('.navbar-bg');
                const offset = Math.min(getBodyScrollTop(), 115);
                const value = `translateY(-${offset}px)`;

                navbar?.style.setProperty('transform', value, 'important');
                navbarBg?.style.setProperty('transform', value, 'important');
            };

            const trimBottomWhitespace = function() {
                const credit = document.querySelector('.add-rule-credit');

                if (!credit || !document.body) {
                    return;
                }

                const creditBottom = credit.getBoundingClientRect().bottom + getBodyScrollTop();
                const maxScrollTop = Math.max(0, creditBottom - document.body.clientHeight + 4);

                if (getBodyScrollTop() > maxScrollTop) {
                    document.body.scrollTop = maxScrollTop;
                }
            };

            const refreshPage = function() {
                normalizePageScroll();
                normalizeSidebarScroll();
                syncNavbarWithScroll();
                trimBottomWhitespace();
            };

            const handleBodyScroll = function() {
                syncNavbarWithScroll();
                trimBottomWhitespace();
            };

            normalizePageScroll();
            normalizeSidebarScroll();
            syncNavbarWithScroll();
            trimBottomWhitespace();
            document.body?.addEventListener('scroll', handleBodyScroll, { passive: true });
            document.addEventListener('DOMContentLoaded', refreshPage);
            window.addEventListener('load', refreshPage);
            window.addEventListener('resize', refreshPage);
            setTimeout(refreshPage, 300);
            setTimeout(refreshPage, 1000);
        })();
    </script>
@endpush
