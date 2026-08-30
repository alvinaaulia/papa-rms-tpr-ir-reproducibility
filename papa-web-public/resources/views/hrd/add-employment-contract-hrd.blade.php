@extends('layouts.app-hrd')

@section('title', 'Tambah Kontrak Kerja')

@push('style')
    <link rel="stylesheet" href="{{ asset('library/select2/dist/css/select2.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/hrd/add-employment-contract-hrd.css') }}">
    <style>
        .form-label {
            color: #D51C48 !important;
        }

        .select2-container .select2-selection--single,
        .select2-container .select2-selection--multiple {
            border: 1.5px solid #D51C48 !important;
            border-radius: 4px;
            height: 38px;
        }

        .select2-container .select2-selection--multiple {
            height: auto;
            min-height: 38px;
        }

        .select2-container--focus .select2-selection--single,
        .select2-container--focus .select2-selection--multiple {
            border-color: #D51C48 !important;
            box-shadow: 0 0 0 0.2rem rgba(213, 28, 72, 0.25) !important;
        }

        .select2-container .select2-selection--single .select2-selection__rendered {
            padding-left: 8px;
            color: #495057;
        }

        .select2-container--default .select2-selection--multiple {
            min-height: 40px !important;
            max-height: 90px !important;
            overflow-y: auto;
            border: 1.5px solid #D51C48 !important;
            border-radius: 4px;
        }

        .select2-selection__rendered {
            padding-left: 8px !important;
            padding-top: 4px !important;
            padding-bottom: 4px !important;
        }

        .select2-search__field {
            /* css untuk mengatur placeholder agar margin atas bawah jadi 0 */
            margin-top: 10px !important;
            margin-bottom: 0 !important;
            justify-content: start !important;
        }

        .select2-selection__choice {
            /* css untuk mengatur pilihan agar tidak mepet dengan silang nya */
            padding: 0 20px !important;
        }
    </style>
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Tambah Kontrak Kerja</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('hrd.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Tambah Kontrak Kerja</div>
                </div>
            </div>

            <div class="section-body">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <h2 class="title-employment-hrd">Formulir Kontrak Kerja</h2>
                        <p class="subtitle-employment-hrd">Isi formulir kontrak kerja dengan benar!</p>
                    </div>
                </div>

                <div class="card shadow-sm border-0 mt-4">
                    <div class="card-header bg-danger text-white fw-bold">
                        Data Pegawai
                    </div>
                    <div class="card-body">
                        <div id="contract-form-feedback"></div>
                        <form id="contract-form" data-mode="create" data-api-base="/api/hrd/contracts"
                            data-redirect="{{ route('employment-contract-hrd') }}">
                            @csrf
                            <div class="row mb-4">
                                <div class="col-md-6 mb-3">
                                    <label for="contract-employee" class="form-label fw-semibold">Nama Karyawan</label>
                                    <select name="id_user" class="form-control custom-select select2"
                                        id="contract-employee" style="border: 1.5px solid #D51C48;" required>
                                        <option value="">Memuat daftar karyawan…</option>
                                    </select>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="contract-number" class="form-label fw-semibold">Nomor Kontrak</label>
                                    <input type="text" id="contract-number" class="form-control border-danger"
                                        placeholder="Mis. 001/SPK/2026" required>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="contract-date" class="form-label fw-semibold">Tanggal Kontrak</label>
                                    <input type="date" id="contract-date" class="form-control border-danger" required>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="leave-stock" class="form-label fw-semibold">Jatah Cuti</label>
                                    <input type="number" id="leave-stock" min="0" value="0"
                                        class="form-control border-danger">
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="start-contract" class="form-label fw-semibold">Mulai Kontrak</label>
                                    <input type="date" id="start-contract" class="form-control border-danger" required>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="end-contract" class="form-label fw-semibold">Selesai Kontrak</label>
                                    <input type="date" id="end-contract" class="form-control border-danger" required>
                                </div>
                            </div>

                            <div class="d-flex justify-content-end">
                                <a href="{{ route('employment-contract-hrd') }}"
                                    class="btn btn-light px-4 shadow-sm mr-2">Batal</a>
                                <button type="submit" id="contract-submit"
                                    class="btn btn-filter px-4 shadow-sm">Buat Kontrak</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('library/select2/dist/js/select2.full.min.js') }}"></script>
    <script src="{{ asset('js/contract/hrd-form.js') }}"></script>
@endpush
