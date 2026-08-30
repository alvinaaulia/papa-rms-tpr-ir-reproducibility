@extends('layouts.app-hrd')

@section('title', 'Edit Data Karyawan')

@push('customStyle')
    <link rel="stylesheet" href="{{ asset('css/custom.css') }}">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">

    <style>
        .card-header-leave {
            padding: 20px;
            border-bottom: 1px solid #f1f1f1;
        }

        .card-header-leave h4 {
            margin: 0;
            font-weight: 700;
        }

        .form-group label {
            font-weight: 600;
            margin-bottom: 8px;
            color: #34395e;
        }

        .form-control {
            min-height: 45px;
            border-radius: 8px;
        }

        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }

        .overtime-button {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 20px;
        }

        .loading-overlay {
            position: absolute;
            inset: 0;
            background: rgba(255,255,255,0.8);
            z-index: 99;
            display: flex;
            justify-content: center;
            align-items: center;
            border-radius: 8px;
        }

        .card {
            position: relative;
        }
    </style>
@endpush

@section('main')

<div class="main-content">

    <section class="section">

        <div class="section-header">

            <h1>Edit Data Karyawan</h1>

            <div class="section-header-breadcrumb">

                <div class="breadcrumb-item active">
                    <a href="{{ route('data-employees-hrd') }}">
                        Data Karyawan
                    </a>
                </div>

                <div class="breadcrumb-item">
                    Edit Data Karyawan
                </div>

            </div>

        </div>

        <div class="section-body">

            <div id="employee-edit-config"
                 data-employee-id="{{ $employeeId ?? '' }}"
                 data-redirect="{{ route('data-employees-hrd') }}">
            </div>

            <div class="row">

                <div class="col-12">

                    <div id="edit-feedback"></div>

                    <form id="edit-employee-form">

                        <div class="card">

                            <div class="card-header-leave">
                                <h4>Data Karyawan</h4>
                            </div>

                            <div class="card-body">

                                <div class="row">

                                    <div class="col-md-6 mb-4">
                                        <div class="form-group">
                                            <label>NIP</label>

                                            <input type="text"
                                                   id="edit-nip"
                                                   class="form-control"
                                                   readonly>
                                        </div>
                                    </div>

                                    <div class="col-md-6 mb-4">
                                        <div class="form-group">

                                            <label>Nama Karyawan *</label>

                                            <input type="text"
                                                   id="edit-name"
                                                   class="form-control"
                                                   required>

                                        </div>
                                    </div>

                                    <div class="col-md-6 mb-4">
                                        <div class="form-group">

                                            <label>Email *</label>

                                            <input type="email"
                                                   id="edit-email"
                                                   class="form-control"
                                                   required>

                                        </div>
                                    </div>

                                    <div class="col-md-6 mb-4">
                                        <div class="form-group">

                                            <label>Jabatan *</label>

                                            <select id="edit-role"
                                                    class="form-control"
                                                    required>

                                                <option value="karyawan">
                                                    Karyawan
                                                </option>

                                                <option value="project manager">
                                                    Project Manager
                                                </option>

                                                <option value="pm">
                                                    PM
                                                </option>

                                                <option value="hrd">
                                                    HRD
                                                </option>

                                            </select>

                                        </div>
                                    </div>

                                    <div class="col-md-6 mb-4">
                                        <div class="form-group">

                                            <label>No Telepon</label>

                                            <input type="text"
                                                   id="edit-phone"
                                                   class="form-control">

                                        </div>
                                    </div>

                                    <div class="col-md-12 mb-4">
                                        <div class="form-group">

                                            <label>Alamat</label>

                                            <textarea id="edit-address"
                                                      class="form-control"
                                                      rows="5"></textarea>

                                        </div>
                                    </div>

                                </div>

                            </div>

                        </div>

                        <div class="overtime-button">

                            <a href="{{ route('data-employees-hrd') }}"
                               class="btn btn-light">

                                Batal

                            </a>

                            <button type="submit"
                                    id="edit-submit"
                                    class="btn btn-danger">

                                Simpan Perubahan

                            </button>

                        </div>

                    </form>

                </div>

            </div>

        </div>

    </section>

</div>

@endsection

@push('scripts')
    <script src="{{ asset('js/data-master/manage-employee/edit-employee.js') }}"></script>
@endpush
