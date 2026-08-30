@extends('layouts.app-director')

@section('title', 'Dashboard Director')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/dashboard-director.css') }}">
@endpush

@section('main')
    @php
        $stats = data_get($dashboardData, 'stats', []);
        $latestPayslips = data_get($dashboardData, 'latest.payslips', collect())->take(2);
        $latestRules = data_get($dashboardData, 'latest.rules', collect())->take(2);
        $latestTaxes = data_get($dashboardData, 'latest.taxes', collect())->take(1);
        $monthLabel = data_get($dashboardData, 'meta.month_label', now()->translatedFormat('F Y'));
        $generatedAt = data_get($dashboardData, 'meta.generated_at', now()->format('d M Y H:i'));
        $pendingPayslipReview = (int) data_get($stats, 'rule_versions_pending', 0)
            + (int) data_get($stats, 'tax_pending', 0)
            + (int) data_get($stats, 'rate_pending', 0);
        $hasActivities = $latestPayslips->isNotEmpty() || $latestRules->isNotEmpty() || $latestTaxes->isNotEmpty();
    @endphp

    <div class="main-content director-dashboard">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap: 12px;">
                <h1 class="mb-0">Dashboard</h1>
                <div class="d-flex align-items-center" style="gap: 10px;">
                    <span class="dashboard-period">
                        <i class="fas fa-calendar-alt"></i>
                        <span>Periode: {{ $monthLabel }}</span>
                    </span>
                    <span class="dashboard-updated">Update: {{ $generatedAt }}</span>
                </div>
            </div>

            <div class="dashboard-alert">
                <i class="fas fa-exclamation-triangle"></i>
                <div>
                    <strong>Proses Gaji Periode {{ $monthLabel }} Belum Selesai</strong>
                    <div class="alert-sub">Terdapat {{ number_format($pendingPayslipReview) }} item yang menunggu review lanjutan.</div>
                </div>
            </div>

            <div class="row dashboard-stats-grid">
                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon blue"><i class="fas fa-users"></i></span>
                            <span class="stat-badge green">Aktif</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'employees_total', 0)) }}</div>
                        <div class="stat-label">Jumlah Karyawan (Keseluruhan)</div>
                        <a href="{{ route('data-employees-director') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Lihat Daftar Karyawan</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon emerald"><i class="fas fa-file-invoice"></i></span>
                            <span class="stat-badge blue">{{ $monthLabel }}</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'payslips_total', 0)) }}</div>
                        <div class="stat-label">Slip Gaji Terbit</div>
                        <div class="stat-sub">{{ number_format((int) data_get($stats, 'payslips_this_month', 0)) }} slip bulan ini</div>
                        <a href="{{ route('payslip-director') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Lihat Slip Gaji</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon violet"><i class="fas fa-gavel"></i></span>
                            <span class="stat-badge violet">Aktif</span>
                        </div>
                        <div class="stat-value">{{ number_format((int) data_get($stats, 'rule_versions_active', 0)) }}</div>
                        <div class="stat-label">Aturan Gaji Aktif</div>
                        <a href="{{ route('rule-approval-director') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Lihat Persetujuan Aturan</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon orange"><i class="fas fa-exclamation-triangle"></i></span>
                            <span class="stat-badge orange">Perlu Review</span>
                        </div>
                        <div class="stat-value">{{ number_format($pendingPayslipReview) }}</div>
                        <div class="stat-label">Item Menunggu Persetujuan</div>
                        <div class="stat-sub">Rule: {{ number_format((int) data_get($stats, 'rule_versions_pending', 0)) }} &middot; Pajak: {{ number_format((int) data_get($stats, 'tax_pending', 0)) }} &middot; Tarif: {{ number_format((int) data_get($stats, 'rate_pending', 0)) }}</div>
                        <a href="{{ route('director-rate-settings') }}" class="stat-link"><i class="fas fa-arrow-right"></i> Lihat Review Tarif</a>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon teal"><i class="fas fa-wallet"></i></span>
                            <span class="stat-badge neutral">{{ $monthLabel }}</span>
                        </div>
                        <div class="stat-value">Rp {{ number_format((float) data_get($stats, 'gross_this_month', 0), 0, ',', '.') }}</div>
                        <div class="stat-label">Gross Salary</div>
                        <div class="stat-sub">Total nilai bruto penggajian bulan ini</div>
                    </div>
                </div>

                <div class="col-xl-4 col-lg-4 col-md-6 col-sm-6 col-12">
                    <div class="dashboard-stat-card">
                        <div class="stat-top">
                            <span class="stat-icon blue"><i class="fas fa-money-check-alt"></i></span>
                            <span class="stat-badge neutral">{{ $monthLabel }}</span>
                        </div>
                        <div class="stat-value">Rp {{ number_format((float) data_get($stats, 'net_this_month', 0), 0, ',', '.') }}</div>
                        <div class="stat-label">Net Salary</div>
                        <div class="stat-sub">Total nilai bersih penggajian bulan ini</div>
                    </div>
                </div>
            </div>

            <div class="dashboard-activity">
                <div class="activity-head">
                    <h4 style="font-size: 1rem;">Aktivitas Terbaru</h4>
                    {{-- <a href="{{ route('payslip-director') }}">Lihat Semua</a> --}}
                </div>
                <div class="activity-list">
                    @if (!$hasActivities)
                        <div class="activity-item">
                            <span class="activity-icon neutral"><i class="fas fa-info"></i></span>
                            <div class="activity-content">
                                <strong>Belum ada aktivitas terbaru</strong>
                                <p>Data aktivitas akan muncul setelah proses penggajian/aturan berjalan.</p>
                            </div>
                        </div>
                    @endif

                    @foreach ($latestPayslips as $slip)
                        <div class="activity-item">
                            <span class="activity-icon green"><i class="fas fa-check"></i></span>
                            <div class="activity-content">
                                <strong>Proses gaji berhasil untuk {{ $slip->masterSalary?->user?->name ?? 'karyawan' }}</strong>
                                <p>Periode {{ optional($slip->salary_date)->translatedFormat('F Y') ?? $monthLabel }} &middot; {{ optional($slip->updated_at)->diffForHumans() ?? '-' }}</p>
                            </div>
                        </div>
                    @endforeach

                    @foreach ($latestRules as $ruleVersion)
                        <div class="activity-item">
                            <span class="activity-icon orange"><i class="fas fa-edit"></i></span>
                            <div class="activity-content">
                                <strong>Aturan "{{ $ruleVersion->rule?->name ?? 'Tanpa Nama' }}" diperbarui</strong>
                                <p>Versi {{ $ruleVersion->version_number ?? $ruleVersion->version ?? '-' }} &middot; {{ optional($ruleVersion->updated_at)->diffForHumans() ?? '-' }}</p>
                            </div>
                        </div>
                    @endforeach

                    @foreach ($latestTaxes as $tax)
                        <div class="activity-item">
                            <span class="activity-icon violet"><i class="fas fa-percentage"></i></span>
                            <div class="activity-content">
                                <strong>Konfigurasi PPh diperbarui</strong>
                                <p>Efektif {{ optional($tax->effective_date)->format('d M Y') ?? '-' }} &middot; {{ optional($tax->updated_at)->diffForHumans() ?? '-' }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    </div>
@endsection
