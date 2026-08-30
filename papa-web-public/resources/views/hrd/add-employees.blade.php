@extends('layouts.app-hrd')

@section('title', 'Tambah Karyawan Baru')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    <style>
        .is-invalid {
            border-color: #dc3545 !important;
        }

        .invalid-feedback {
            display: block;
            width: 100%;
            margin-top: 0.25rem;
            font-size: 0.875em;
            color: #dc3545;
        }

        .spinner-border-sm {
            width: 1rem;
            height: 1rem;
        }

        .btn-container {
            display: flex;
            gap: 10px;
        }
    </style>
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Tambah Karyawan Baru</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('hrd.dashboard') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Tambah Karyawan Baru</div>
                </div>
            </div>

            <div class="section-body">
                <div class="sub-head-leave">
                    <div class="title-leave">
                        <div class="title-lead">
                            Tambah/Undang Karyawan Baru
                        </div>
                        <div class="sub-head" style="font-size: 1rem; padding-left: 20px;">
                            Tambah/undang lewat sini!
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-12">
                        <!-- Hapus action dan method, biarkan JavaScript yang handle -->
                        <form id="addEmployeeForm">
                            <div class="card">
                                <div class="card-header-leave">
                                    <h4>Undang Lewat Email</h4>
                                </div>
                                <div class="card-body">
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <label style="color: #d51c48; font-weight: bold;">Nama Lengkap</label>
                                                <input type="text" class="form-control total-pay"
                                                    placeholder="Nama Karyawan" name="name" required>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <label style="color: #d51c48; font-weight: bold;">Jabatan</label>
                                                <select class="select2 form-control" name="role" required>
                                                    <option value="" disabled selected>Pilih Jabatan</option>
                                                    <option value="karyawan">Karyawan</option>
                                                    <option value="project manager">Project Manager</option>
                                                    <option value="hrd">HRD</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <label style="color: #d51c48; font-weight: bold;">Email</label>
                                                <input type="email" class="form-control total-pay" placeholder="Email"
                                                    name="email" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="overtime-button">
                                <button type="submit" class="btn btn-danger rounded-pill px-5" id="submitBtn">Kirim</button>
                                <a href="{{ route('data-employees-hrd') }}" class="btn btn-secondary rounded-pill px-5 ml-2">Batal</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('customScript')
    <script src="{{ asset('js/data-master/manage-employee/add-employee.js') }}"></script>

    <script>
        $(document).ready(function() {
            $('.select2').select2();

            // Prevent default form submission
            $('#addEmployeeForm').on('submit', function(e) {
                e.preventDefault();
                return false;
            });

            // Real-time validation cleanup
            $('input, select').on('input change', function() {
                $(this).removeClass('is-invalid');
                $(this).siblings('.invalid-feedback').remove();
            });
        });
    </script>
@endpush
