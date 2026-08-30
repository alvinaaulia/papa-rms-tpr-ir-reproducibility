@php
    $showEmployeeFilter = $showEmployeeFilter ?? false;
    $printLabel = $printLabel ?? 'Cetak PDF';
@endphp

<div class="card presence-recap-filter-card shadow-sm no-print mb-3">
    <div class="presence-recap-filter-header">
        <div class="d-flex align-items-center" style="gap: 12px;">
            <span class="presence-recap-filter-icon" aria-hidden="true">
                <i class="fas fa-sliders-h"></i>
            </span>
            <div>
                <h5 class="presence-recap-filter-title">Filter Laporan</h5>
                <p class="presence-recap-filter-desc">
                    Pilih periode{{ $showEmployeeFilter ? ' dan karyawan' : '' }}, lalu tampilkan rekap absensi
                </p>
            </div>
        </div>
    </div>
    <div class="card-body pt-3 pb-3">
        <form id="presenceRecapForm" class="presence-recap-filter-form">
            <div class="presence-recap-form-grid">
                <div class="presence-recap-form-group">
                    <label class="presence-recap-label" for="recapBulan">
                        <i class="far fa-calendar-alt"></i> Bulan
                    </label>
                    <select class="form-control presence-recap-native-select" id="recapBulan" name="bulan" required>
                        <option value="" disabled selected>Pilih Bulan</option>
                        <option value="1">Januari</option>
                        <option value="2">Februari</option>
                        <option value="3">Maret</option>
                        <option value="4">April</option>
                        <option value="5">Mei</option>
                        <option value="6">Juni</option>
                        <option value="7">Juli</option>
                        <option value="8">Agustus</option>
                        <option value="9">September</option>
                        <option value="10">Oktober</option>
                        <option value="11">November</option>
                        <option value="12">Desember</option>
                    </select>
                </div>
                <div class="presence-recap-form-group">
                    <label class="presence-recap-label" for="recapTahun">
                        <i class="far fa-calendar"></i> Tahun
                    </label>
                    <select class="form-control presence-recap-native-select" id="recapTahun" name="tahun">
                        @for ($y = date('Y'); $y >= date('Y') - 3; $y--)
                            <option value="{{ $y }}" {{ $y == date('Y') ? 'selected' : '' }}>{{ $y }}</option>
                        @endfor
                    </select>
                </div>
                @if ($showEmployeeFilter)
                    <div class="presence-recap-form-group">
                        <label class="presence-recap-label" for="recapFilterEmployee">
                            <i class="fas fa-user"></i> Karyawan
                        </label>
                        <select class="presence-recap-select presence-employee-select select2-recap-employee" id="recapFilterEmployee">
                            <option value="">Semua Karyawan</option>
                        </select>
                    </div>
                @endif
            </div>
            <div class="presence-recap-toolbar">
                <button type="submit" class="btn presence-recap-btn presence-recap-btn-show" id="btnTampilkanRecap"
                    data-icon="fas fa-search">
                    <i class="fas fa-search" aria-hidden="true"></i>
                    <span class="btn-label">Tampilkan Data</span>
                </button>
                <button type="button" class="btn presence-recap-btn presence-recap-btn-print" id="btnCetakRecap"
                    disabled title="Tampilkan data terlebih dahulu" data-icon="fas fa-file-pdf">
                    <i class="fas fa-file-pdf" aria-hidden="true"></i>
                    <span class="btn-label">{{ $printLabel }}</span>
                </button>
            </div>
        </form>
    </div>
</div>
