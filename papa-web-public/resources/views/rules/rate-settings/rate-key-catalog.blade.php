@extends('layouts.app-hrd')

@section('title', 'Katalog Kunci Tarif')

@php
    use App\Models\Rules\PayrollRateKeyCatalog;

    $catalogs = $catalogs ?? new \Illuminate\Pagination\LengthAwarePaginator([], 0, 20);
    $editingCatalog = $editingCatalog ?? null;
    $rateTypeOptions = $rateTypeOptions ?? \App\Models\Rules\PayrollRateSetting::rateTypeOptions();
    $unitOptions = $unitOptions ?? \App\Models\Rules\PayrollRateSetting::unitOptions();
    $existingRateKeys = $existingRateKeys ?? [];

    $allRows = $catalogs->getCollection();
    $totalCount = method_exists($catalogs, 'total') ? $catalogs->total() : $catalogs->count();
    $systemCount = $allRows->where('is_system', true)->count();
    $customCount = $allRows->where('is_system', false)->count();
    $activeCount = $allRows->where('is_active', true)->count();
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/tax/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/rate-settings/rate-key-catalog.css') }}?v={{ filemtime(public_path('css/payroll/rules/rate-settings/rate-key-catalog.css')) }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1 class="mb-0">Katalog Kunci Tarif</h1>
                    <div class="text-muted">Kelola daftar kode kunci tarif yang akan muncul di form Tambah Tarif Payroll.</div>
                </div>
            </div>

            @if (session('success'))
                <div class="alert alert-success">{{ session('success') }}</div>
            @endif

            @if (session('error'))
                <div class="alert alert-danger">{{ session('error') }}</div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger mb-3">
                    <div class="font-weight-600 mb-1">Gagal menyimpan data:</div>
                    <ul class="mb-0 pl-3">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="card tax-summary-card">
                <div class="card-body pb-1">
                    <div class="tax-summary">
                        <div class="row mb-0">
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Total Key</div>
                                    <div class="tax-stat-value">{{ $totalCount }}</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">System Key</div>
                                    <div class="tax-stat-value">{{ $systemCount }}</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Custom Key</div>
                                    <div class="tax-stat-value">{{ $customCount }}</div>
                                </div>
                            </div>
                            <div class="col-md-3 col-sm-6 mb-3">
                                <div class="tax-stat-card">
                                    <div class="tax-stat-label">Aktif (Halaman Ini)</div>
                                    <div class="tax-stat-value is-active">{{ $activeCount }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card tax-card">
                <div class="card-body">
                    <div class="tax-tools">
                        <form id="rateKeyCatalogFilterForm" class="tax-filter-form">
                            <div class="tax-filter-bar">
                                <label for="statusFilter" class="mb-1 font-weight-600">Filter Status</label>
                                <select id="statusFilter" class="form-control select2">
                                    <option value="all">Semua Status</option>
                                    <option value="active">Aktif</option>
                                    <option value="inactive">Nonaktif</option>
                                </select>
                            </div>

                            <div class="tax-type-filter-bar">
                                <label for="typeFilter" class="mb-1 font-weight-600">Filter Tipe</label>
                                <select id="typeFilter" class="form-control select2">
                                    <option value="all">Semua Tipe</option>
                                    <option value="earning">Earning</option>
                                    <option value="deduction">Deduction</option>
                                </select>
                            </div>

                            <div class="tax-search-bar">
                                <label for="searchInput" class="mb-1 font-weight-600">Cari Tarif</label>
                                <input type="text" id="searchInput" class="form-control tax-search-input"
                                    placeholder="Cari kode kunci, nama tampil, satuan, atau deskripsi...">
                            </div>
                        </form>

                        <div class="tax-action">
                            <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addRateKeyModal">
                                <i class="fas fa-plus"></i> Tambah Kunci Tarif
                            </button>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover tax-table rate-key-catalog-table mb-0">
                            <thead>
                                <tr>
                                    <th>Kode Kunci</th>
                                    <th>Nama Tampil</th>
                                    <th>Status Tarif</th>
                                    <th>Satuan</th>
                                    <th>Sumber</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($catalogs as $catalog)
                                    <tr class="tax-row"
                                        data-status="{{ $catalog->is_active ? 'active' : 'inactive' }}"
                                        data-type="{{ strtolower($catalog->rate_type === 'DEDUCTION' ? 'deduction' : 'earning') }}">
                                        <td>
                                            <div class="tax-name">{{ $catalog->rate_key }}</div>
                                            <div class="tax-code">{{ $catalog->description ?: '-' }}</div>
                                        </td>
                                        <td>{{ $catalog->label }}</td>
                                        <td>
                                            <span class="status-badge {{ $catalog->rate_type === 'DEDUCTION' ? 'status-rejected' : 'status-active' }}">
                                                {{ $catalog->rate_type === 'DEDUCTION' ? 'Deduction' : 'Earning' }}
                                            </span>
                                        </td>
                                        <td>{{ $catalog->unit }}</td>
                                        <td>
                                            <span class="status-badge {{ $catalog->is_system ? 'status-approved' : 'status-draft' }}">
                                                {{ $catalog->is_system ? 'System' : 'Custom' }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="status-badge {{ $catalog->is_active ? 'status-active' : 'status-inactive' }}">
                                                {{ $catalog->is_active ? 'Aktif' : 'Nonaktif' }}
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex flex-wrap" style="gap:8px;">
                                                <button type="button" class="btn btn-sm btn-primary"
                                                    data-toggle="modal"
                                                    data-target="#editRateKeyModal-{{ $catalog->id }}">
                                                    Edit
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-5">
                                            Katalog kunci tarif belum tersedia.
                                        </td>
                                    </tr>
                                @endforelse
                                <tr id="filtered-empty-row" style="display: none;">
                                    <td colspan="7" class="text-center text-muted py-4">
                                        Tidak ada data tarif yang cocok dengan filter.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="table-footer">
                        <div>
                            <small class="text-muted">
                                @if (method_exists($catalogs, 'total'))
                                    Menampilkan {{ $catalogs->firstItem() ?? 0 }} sampai {{ $catalogs->lastItem() ?? 0 }} dari {{ $catalogs->total() }} data
                                @else
                                    Menampilkan {{ $catalogs->count() }} data
                                @endif
                            </small>
                        </div>
                        <div>
                            @if (method_exists($catalogs, 'links'))
                                {{ $catalogs->links() }}
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade rate-key-catalog-modal rate-key-create-modal" id="addRateKeyModal" data-backdrop="false" tabindex="-1" role="dialog"
                aria-labelledby="addRateKeyModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
                    <div class="modal-content rate-key-modal-content">
                        <form method="POST" action="{{ route('hrd.rate-key-catalog.store') }}" class="rate-key-modal-form">
                            @csrf
                            <input type="hidden" name="form_mode" value="add">

                            <div class="modal-header rate-key-modal-header">
                                <div class="rate-key-modal-heading">
                                    <div class="rate-key-modal-eyebrow">
                                        <i class="fas fa-key"></i>
                                        Katalog Tarif
                                    </div>
                                    <h5 class="modal-title" id="addRateKeyModalLabel">Tambah Kunci Tarif Baru</h5>
                                    <p>Tambahkan identitas kunci yang akan tersedia pada form master tarif payroll.</p>
                                </div>
                            </div>

                            <div class="modal-body rate-key-modal-body">
                                <div class="rate-key-intro">
                                    <div class="rate-key-intro-icon">
                                        <i class="fas fa-circle-info"></i>
                                    </div>
                                    <div>
                                        <div class="rate-key-intro-title">Panduan Pengisian</div>
                                        <p>Gunakan kode yang singkat dan konsisten karena kode akan dipakai sebagai referensi sistem.</p>
                                    </div>
                                </div>

                                <div class="rate-key-field-panel">
                                    <div class="rate-key-field-panel-title">Identitas Kunci</div>
                                    <div class="form-row">
                                        <div class="form-group col-md-6">
                                            <div class="rate-key-field-label-row rate-key-code-label-row">
                                                <label for="add_rate_key" class="mb-0">Kode Kunci Tarif</label>
                                                <div class="rate-key-code-tools">
                                                    <button type="button" class="btn btn-link p-0" id="toggle_rate_key_mode">Edit manual</button>
                                                    <button type="button" class="btn btn-link p-0" id="apply_rate_key_suggestion">Gunakan saran</button>
                                                </div>
                                            </div>
                                            <input type="text" name="rate_key" id="add_rate_key" class="form-control"
                                                value="{{ old('form_mode') === 'add' ? old('rate_key') : '' }}"
                                                placeholder="Contoh: weekend_overtime_per_hour" autocomplete="off"
                                                maxlength="80" pattern="[a-z][a-z0-9_]*" required>
                                            <small class="form-text text-muted rate-key-suggestion" id="add_rate_key_suggestion">
                                                Kode akan dibuat otomatis dari nama tampil.
                                            </small>
                                            <div id="rate_key_validation_warning" class="rate-key-duplicate-warning">
                                                Kunci tarif sudah terdaftar. Gunakan kode lain.
                                            </div>
                                        </div>
                                        <div class="form-group col-md-6">
                                            <div class="rate-key-field-label-row">
                                                <label for="add_label" class="mb-0">Nama Tampil</label>
                                            </div>
                                            <input type="text" name="label" id="add_label" class="form-control"
                                                value="{{ old('form_mode') === 'add' ? old('label') : '' }}"
                                                placeholder="Contoh: Lembur Weekend per Jam" autocomplete="off" required>
                                            <small class="form-text text-muted">Nama yang akan terlihat oleh pengguna.</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="rate-key-field-panel">
                                    <div class="rate-key-field-panel-title">Konfigurasi Tarif</div>
                                    <div class="form-row">
                                        <div class="form-group col-md-6">
                                            <label for="add_rate_type">Status Tarif</label>
                                            <select name="rate_type" id="add_rate_type" class="form-control" required>
                                                <option value="">Pilih status tarif</option>
                                                @foreach ($rateTypeOptions as $typeValue => $typeLabel)
                                                    <option value="{{ $typeValue }}"
                                                        @selected(old('form_mode') === 'add' && old('rate_type') === $typeValue)>
                                                        {{ $typeLabel }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="form-group col-md-6">
                                            <label for="add_unit">Satuan</label>
                                            <select name="unit" id="add_unit" class="form-control" required>
                                                <option value="">Pilih satuan</option>
                                                @foreach ($unitOptions as $unitValue => $unitLabel)
                                                    <option value="{{ $unitValue }}"
                                                        @selected(old('form_mode') === 'add' && old('unit') === $unitValue)>
                                                        {{ $unitLabel }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>

                                    <input type="hidden" name="is_active" value="1">
                                </div>

                                <div class="rate-key-field-panel mb-0">
                                    <div class="rate-key-field-panel-title">Keterangan</div>
                                    <div class="form-group mb-0">
                                        <label for="add_description">Deskripsi</label>
                                        <textarea name="description" id="add_description" class="form-control" rows="3"
                                            placeholder="Jelaskan fungsi atau kondisi penggunaan kunci tarif ini">{{ old('form_mode') === 'add' ? old('description') : '' }}</textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="modal-footer rate-key-modal-footer">
                                <div class="rate-key-footer-note">
                                    <i class="fas fa-shield-halved"></i>
                                    Pastikan kode kunci sudah benar karena kode tidak dapat diubah setelah disimpan.
                                </div>
                                <div class="rate-key-modal-actions">
                                    <button type="button" class="btn btn-light" data-dismiss="modal">Batal</button>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-save"></i> Simpan Kunci
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            @foreach ($catalogs as $catalog)
                @php
                    $isErrorTarget = old('form_mode') === 'edit' && (int) old('catalog_id') === (int) $catalog->id;
                @endphp
                <div class="modal fade rate-key-catalog-modal rate-key-edit-modal" id="editRateKeyModal-{{ $catalog->id }}"
                    data-backdrop="false" tabindex="-1" role="dialog"
                    aria-labelledby="editRateKeyModalLabel-{{ $catalog->id }}" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
                        <div class="modal-content rate-key-modal-content">
                            <form method="POST" action="{{ route('hrd.rate-key-catalog.update', ['catalogId' => $catalog->id]) }}"
                                class="rate-key-modal-form">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="form_mode" value="edit">
                                <input type="hidden" name="catalog_id" value="{{ $catalog->id }}">

                                <div class="modal-header rate-key-modal-header">
                                    <div class="rate-key-modal-heading">
                                        <div class="rate-key-modal-eyebrow">
                                            <i class="fas fa-pen-to-square"></i>
                                            Katalog Tarif
                                        </div>
                                        <h5 class="modal-title" id="editRateKeyModalLabel-{{ $catalog->id }}">Edit Kunci Tarif</h5>
                                        <p>Perbarui informasi dan konfigurasi kunci tarif <strong>{{ $catalog->rate_key }}</strong>.</p>
                                    </div>
                                </div>

                                <div class="modal-body rate-key-modal-body">
                                    <div class="rate-key-intro {{ $catalog->is_system ? 'is-locked' : '' }}">
                                        <div class="rate-key-intro-icon">
                                            <i class="fas {{ $catalog->is_system ? 'fa-lock' : 'fa-circle-info' }}"></i>
                                        </div>
                                        <div>
                                            <div class="rate-key-intro-title">
                                                {{ $catalog->is_system ? 'Kunci Sistem' : 'Panduan Perubahan' }}
                                            </div>
                                            <p>
                                                @if ($catalog->is_system)
                                                    Status tarif, satuan, dan status aktif dikunci untuk menjaga konsistensi sistem.
                                                @else
                                                    Pastikan perubahan tetap sesuai dengan fungsi kunci pada master tarif payroll.
                                                @endif
                                            </p>
                                        </div>
                                    </div>

                                    <div class="rate-key-field-panel">
                                        <div class="rate-key-field-panel-title">Identitas Kunci</div>
                                        <div class="form-row">
                                            <div class="form-group col-md-6">
                                                <label for="edit_rate_key_{{ $catalog->id }}">Kode Kunci Tarif</label>
                                                <input type="text" id="edit_rate_key_{{ $catalog->id }}" class="form-control"
                                                    value="{{ $catalog->rate_key }}" readonly>
                                                <small class="form-text text-muted">Kode bersifat permanen dan tidak dapat diubah.</small>
                                            </div>
                                            <div class="form-group col-md-6">
                                                <label for="edit_label_{{ $catalog->id }}">Nama Tampil</label>
                                                <input type="text" name="label" id="edit_label_{{ $catalog->id }}" class="form-control"
                                                    value="{{ $isErrorTarget ? old('label') : $catalog->label }}"
                                                    placeholder="Contoh: Lembur Weekend per Jam" required>
                                                <small class="form-text text-muted">Nama yang akan terlihat oleh pengguna.</small>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="rate-key-field-panel">
                                        <div class="rate-key-field-panel-title">Konfigurasi Tarif</div>
                                        <div class="form-row">
                                            <div class="form-group col-md-6">
                                                <label for="edit_rate_type_{{ $catalog->id }}">Status Tarif</label>
                                                <select name="rate_type" id="edit_rate_type_{{ $catalog->id }}" class="form-control"
                                                    required @if ($catalog->is_system) disabled @endif>
                                                    <option value="">Pilih status tarif</option>
                                                    @foreach ($rateTypeOptions as $typeValue => $typeLabel)
                                                        <option value="{{ $typeValue }}"
                                                            @selected(($isErrorTarget ? old('rate_type') : $catalog->rate_type) === $typeValue)>
                                                            {{ $typeLabel }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @if ($catalog->is_system)
                                                    <input type="hidden" name="rate_type" value="{{ $catalog->rate_type }}">
                                                @endif
                                            </div>
                                            <div class="form-group col-md-6">
                                                <label for="edit_unit_{{ $catalog->id }}">Satuan</label>
                                                <select name="unit" id="edit_unit_{{ $catalog->id }}" class="form-control" required
                                                    @if ($catalog->is_system) disabled @endif>
                                                    <option value="">Pilih satuan</option>
                                                    @foreach ($unitOptions as $unitValue => $unitLabel)
                                                        <option value="{{ $unitValue }}"
                                                            @selected(($isErrorTarget ? old('unit') : $catalog->unit) === $unitValue)>
                                                            {{ $unitLabel }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @if ($catalog->is_system)
                                                    <input type="hidden" name="unit" value="{{ $catalog->unit }}">
                                                @endif
                                            </div>
                                        </div>

                                        @php
                                            $editActiveChecked = $isErrorTarget
                                                ? (int) old('is_active', 0) === 1
                                                : (bool) $catalog->is_active;
                                        @endphp
                                        <label class="rate-key-active-option {{ $catalog->is_system ? 'is-disabled' : '' }}"
                                            for="edit_is_active_{{ $catalog->id }}">
                                            @if (!$catalog->is_system)
                                                <input type="hidden" name="is_active" value="0">
                                            @endif
                                            <input type="checkbox" name="is_active" value="1"
                                                id="edit_is_active_{{ $catalog->id }}" @checked($editActiveChecked)
                                                @if ($catalog->is_system) disabled @endif>
                                            <span class="rate-key-active-check">
                                                <i class="fas fa-check"></i>
                                            </span>
                                            <span>
                                                <strong>Aktifkan kunci tarif</strong>
                                                <small>
                                                    {{ $catalog->is_system
                                                        ? 'Kunci sistem selalu aktif dan tidak dapat dinonaktifkan.'
                                                        : 'Kunci tersedia untuk dipilih saat membuat master tarif.' }}
                                                </small>
                                            </span>
                                            @if ($catalog->is_system)
                                                <input type="hidden" name="is_active" value="1">
                                            @endif
                                        </label>
                                    </div>

                                    <div class="rate-key-field-panel mb-0">
                                        <div class="rate-key-field-panel-title">Keterangan</div>
                                        <div class="form-group mb-0">
                                            <label for="edit_description_{{ $catalog->id }}">Deskripsi</label>
                                            <textarea name="description" id="edit_description_{{ $catalog->id }}" class="form-control" rows="3"
                                                placeholder="Jelaskan fungsi atau kondisi penggunaan kunci tarif ini">{{ $isErrorTarget ? old('description') : $catalog->description }}</textarea>
                                        </div>
                                    </div>
                                </div>

                                <div class="modal-footer rate-key-modal-footer">
                                    <div class="rate-key-footer-note">
                                        <i class="fas fa-shield-halved"></i>
                                        Perubahan akan langsung diterapkan pada katalog kunci tarif.
                                    </div>
                                    <div class="rate-key-modal-actions">
                                        <button type="button" class="btn btn-light" data-dismiss="modal">Batal</button>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-save"></i> Simpan Perubahan
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach
        </section>
    </div>
@endsection

@push('scripts')
    <script type="application/json" id="rate-key-catalog-config">
        {!! json_encode([
            'existingRateKeys' => $existingRateKeys,
            'rateKeyMaxLength' => 80,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <script src="{{ asset('js/payroll/rules/rate-settings/rate-key-catalog.js') }}?v={{ filemtime(public_path('js/payroll/rules/rate-settings/rate-key-catalog.js')) }}"></script>
    <script>
        $(function() {
            $(document).on('hidden.bs.modal', '.modal', function() {
                $('body').removeClass('modal-open');
                $('.modal-backdrop').remove();
            });

            @if ($errors->any())
                @if (old('form_mode') === 'add')
                    $('#addRateKeyModal').modal('show');
                @elseif (old('form_mode') === 'edit' && old('catalog_id'))
                    $('#editRateKeyModal-{{ (int) old('catalog_id') }}').modal('show');
                @endif
            @elseif ($editingCatalog instanceof PayrollRateKeyCatalog)
                $('#editRateKeyModal-{{ (int) $editingCatalog->id }}').modal('show');
            @endif
        });
    </script>
@endpush
