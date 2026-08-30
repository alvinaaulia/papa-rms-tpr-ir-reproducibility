@extends('layouts.app-hrd')

@section('title', 'Komponen Gaji')

@php
    $componentsCollection = collect(method_exists($components, 'items') ? $components->items() : $components);
    $totalComponentCount = $componentsCollection->count();
    $activeComponentCount = $componentsCollection->filter(fn($componentItem) => (bool) ($componentItem->is_active ?? false))->count();
    $inactiveComponentCount = max($totalComponentCount - $activeComponentCount, 0);
@endphp

@push('style')
    <!-- CSS Libraries -->
    <link rel="stylesheet" href="{{ asset('library/jqvmap/dist/jqvmap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('library/summernote/dist/summernote-bs4.min.css') }}">

    <link rel="stylesheet" href="{{ asset('css/payroll/rules/components/salary-components.css') }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center">
                <div>
                    <h1>Daftar Komponen Gaji</h1>
                    <div class="page-subtitle" style="margin-top: 1px;">
                        Kelola komponen earning dan deduction untuk perhitungan gaji
                    </div>
                </div>
            </div>

            <div class="section-body">
                <div class="card component-card mb-4">
                    <div class="card-body pb-1">
                        <div class="row component-stats mb-0">
                            <div class="col-md-4 col-sm-6 mb-3">
                                <div class="component-stat-card">
                                    <div class="component-stat-label">Total Jumlah Komponen</div>
                                    <div class="component-stat-value">{{ $totalComponentCount }}</div>
                                </div>
                            </div>
                            <div class="col-md-4 col-sm-6 mb-3">
                                <div class="component-stat-card">
                                    <div class="component-stat-label">Jumlah Komponen Aktif</div>
                                    <div class="component-stat-value is-active">{{ $activeComponentCount }}</div>
                                </div>
                            </div>
                            <div class="col-md-4 col-sm-6 mb-3">
                                <div class="component-stat-card">
                                    <div class="component-stat-label">Jumlah Komponen Tidak Aktif</div>
                                    <div class="component-stat-value is-inactive">{{ $inactiveComponentCount }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card component-card">
                    <div class="card-body">
                        <div class="component-tools">
                            <form id="componentFilterForm" method="GET" action="{{ route('hrd.components') }}"
                                class="component-filter-form">
                                <div class="component-filter-bar">
                                    <label for="statusFilter" class="mb-1 font-weight-600">Filter Status</label>
                                    <select id="statusFilter" name="status" class="form-control select2">
                                        <option value="all" {{ ($filters['status'] ?? 'all') === 'all' ? 'selected' : '' }}>
                                            Semua Status</option>
                                        <option value="active" {{ ($filters['status'] ?? '') === 'active' ? 'selected' : '' }}>
                                            Aktif</option>
                                        <option value="inactive"
                                            {{ ($filters['status'] ?? '') === 'inactive' ? 'selected' : '' }}>Non-aktif</option>
                                    </select>
                                </div>

                                <div class="component-search-bar">
                                    <label for="searchInput" class="mb-1 font-weight-600">Cari Komponen</label>
                                    <input type="text" id="searchInput" name="search" value="{{ $filters['search'] ?? '' }}"
                                        class="form-control component-search-input"
                                        placeholder="Cari nama/kode/deskripsi komponen...">
                                </div>

                            </form>

                            <div class="component-action">
                                <a href="{{ route('hrd.add-components') }}" class="btn btn-primary">
                                    <i class="fas fa-plus"></i> Tambah Komponen
                                </a>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover component-table mb-0">
                                <thead>
                                    <tr>
                                        <th>NAMA KOMPONEN</th>
                                        <th>KATEGORI</th>
                                        <th>PENGGUNAAN</th>
                                        <th>STATUS</th>
                                        <th class="text-right">AKSI</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($components as $component)
                                        <tr class="component-row"
                                            data-status="{{ $component->is_active ? 'active' : 'inactive' }}">
                                            <td>
                                                <div class="component-item">
                                                    <div class="component-icon">
                                                        <i class="fas fa-cube"></i>
                                                    </div>
                                                    <div class="component-copy">
                                                        <strong class="component-name">{{ $component->component_name }}</strong>
                                                        <small class="text-muted component-description">
                                                            {{ $component->description ?? '-' }}
                                                        </small>
                                                    </div>
                                                </div>
                                            </td>

                                            {{-- KATEGORI --}}
                                            <td>
                                                @if ($component->component_type === 'EARNING')
                                                    <span class="badge-earning">+ Earning</span>
                                                @else
                                                    <span class="badge-deduction">- Deduction</span>
                                                @endif
                                            </td>

                                            {{-- PENGGUNAAN --}}
                                            <td>
                                                <span class="badge-usage">
                                                    {{ $component->rule_versions_count ?? 0 }}x dipakai
                                                </span>
                                            </td>

                                            {{-- STATUS --}}
                                            <td>
                                                @if ($component->is_active)
                                                    <span class="badge-active">Aktif</span>
                                                @else
                                                    <span class="badge-inactive">Non-aktif</span>
                                                @endif
                                            </td>

                                            {{-- AKSI --}}
                                            <td class="text-right">
                                                {{-- <a href="{{ route('hrd.components.edit', $component) }}"
                                                    class="btn {{ ($component->rule_versions_count ?? 0) > 0 ? 'btn-secondary' : 'btn-warning' }} btn-sm mr-1">
                                                    {{ ($component->rule_versions_count ?? 0) > 0 ? 'Edit Terkunci' : 'Edit' }}
                                                </a> --}}
                                                <a href="{{ url('/hrd/components/' . $component->component_id) }}"
                                                    class="btn btn-primary btn-sm">
                                                    Detail
                                                </a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="5" class="text-center text-muted py-4">
                                                Belum ada komponen yang dibuat.
                                            </td>
                                        </tr>
                                    @endforelse
                                    <tr id="filtered-empty-row" style="display: none;">
                                        <td colspan="5" class="text-center text-muted py-4">
                                            Tidak ada komponen yang cocok dengan filter.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="table-footer">
                            <div>
                                <small class="text-muted">
                                    Showing {{ $components->firstItem() ?? 0 }}
                                    to {{ $components->lastItem() ?? 0 }}
                                    of {{ $components->total() }} components
                                </small>
                            </div>

                            <div>
                                {{ $components->links() }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <!-- JS Libraies -->
    <script src="{{ asset('library/simpleweather/jquery.simpleWeather.min.js') }}"></script>
    <script src="{{ asset('library/chart.js/dist/Chart.min.js') }}"></script>
    <script src="{{ asset('library/jqvmap/dist/jquery.vmap.min.js') }}"></script>
    <script src="{{ asset('library/jqvmap/dist/maps/jquery.vmap.world.js') }}"></script>
    <script src="{{ asset('library/summernote/dist/summernote-bs4.min.js') }}"></script>
    <script src="{{ asset('library/chocolat/dist/js/jquery.chocolat.min.js') }}"></script>

    <!-- Page Specific JS File -->
    <script src="{{ asset('js/page/index-0.js') }}"></script>
    <script src="{{ asset('js/payroll/rules/components/salary-components.js') }}"></script>
@endpush

