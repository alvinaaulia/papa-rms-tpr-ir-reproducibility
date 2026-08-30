@extends('layouts.app-director')

@section('title', 'Rincian Data Karyawan')

@push('customStyle')
    <link rel="stylesheet" href="{{ asset('css/custom.css') }}">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
@endpush

@section('main')
<div class="main-content">
    <section class="section">

        <div class="section-header">
            <h1>Rincian Data Karyawan</h1>

            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item active">
                    <a href="{{ route('data-employees-director') }}">
                        Data Karyawan
                    </a>
                </div>

                <div class="breadcrumb-item">
                    Detail Karyawan
                </div>
            </div>
        </div>

        <div class="section-body">

            <div class="sub-head-leave">
                <div class="title-leave">
                    <div class="title-lead">
                        Rincian Data Karyawan
                    </div>

                    <div class="sub-head" style="font-size: 1rem; padding-left: 20px;">
                        Daftar Data Karyawan
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-12">

                    <form>

                        {{-- DATA KARYAWAN --}}
                        <div class="card">
                            <div class="card-header-leave">
                                <h4>Data Karyawan</h4>
                            </div>

                            <div class="card-body">

                                <div class="employee-data">

                                    <div class="form-employee">
                                        <label>NIP</label>
                                        <input type="text" id="nip" class="form-control" readonly>
                                    </div>

                                    <div class="form-employee">
                                        <label>Nama Karyawan</label>
                                        <input type="text" id="employee_name" class="form-control" readonly>
                                    </div>

                                    <div class="form-employee">
                                        <label>Email</label>
                                        <input type="text" id="employee_email" class="form-control" readonly>
                                    </div>

                                    <div class="form-employee">
                                        <label>Jenis Karyawan</label>
                                        <input type="text" id="employee_type" class="form-control" readonly>
                                    </div>

                                </div>
                            </div>
                        </div>

                        {{-- FORM DATA --}}
                        <div class="card">

                            <div class="card-header-leave">
                                <h4>Form Data Karyawan</h4>
                            </div>

                            <div class="card-body">

                                <div class="employee-data">

                                    <div class="form-employee">
                                        <label>Jenis Kelamin</label>
                                        <input type="text" id="gender" class="form-control" readonly>
                                    </div>

                                    <div class="form-employee">
                                        <label>Tempat Lahir</label>
                                        <input type="text" id="birth_place" class="form-control" readonly>
                                    </div>

                                    <div class="form-employee">
                                        <label>Tanggal Lahir</label>
                                        <input type="date" id="birth_date" class="form-control" readonly>
                                    </div>

                                    <div class="form-employee">
                                        <label>NIK</label>
                                        <input type="text" id="nik" class="form-control" readonly>
                                    </div>

                                </div>

                                <div class="employee-data-wrapper">

                                    <div class="employee-data" style="width: 26%;">
                                        <div class="form-employee employee-address" style="padding: 0;">
                                            <label>Alamat</label>

                                            <textarea id="address" class="form-control" readonly></textarea>
                                        </div>
                                    </div>

                                    <div class="second-wrapper" style="width: 74%;">

                                        <div class="employee-data" style="padding: 1rem 1rem 1rem 0;">

                                            <div class="form-employee">
                                                <label>Kecamatan</label>
                                                <input type="text" id="district" class="form-control" readonly>
                                            </div>

                                            <div class="form-employee">
                                                <label>Kabupaten</label>
                                                <input type="text" id="regency" class="form-control" readonly>
                                            </div>

                                            <div class="form-employee">
                                                <label>Provinsi</label>
                                                <input type="text" id="province" class="form-control" readonly>
                                            </div>

                                        </div>

                                        <div class="employee-data" style="padding: 1rem 1rem 1rem 0;">

                                            <div class="form-employee">
                                                <label>No Telepon</label>
                                                <input type="text" id="phone" class="form-control" readonly>
                                            </div>

                                        </div>

                                    </div>
                                </div>

                            </div>
                        </div>

                        {{-- PENDIDIKAN --}}
                        <div class="card">

                            <div class="card-header-leave">
                                <h4>Pendidikan Terakhir</h4>
                            </div>

                            <div class="card-body">

                                <div class="employee-data">

                                    <div class="form-employee">
                                        <label>Jurusan</label>
                                        <input type="text" id="major" class="form-control" readonly>
                                    </div>

                                    <div class="form-employee">
                                        <label>Instansi</label>
                                        <input type="text" id="institution" class="form-control" readonly>
                                    </div>

                                    <div class="form-employee">
                                        <label>Tahun Lulus</label>
                                        <input type="text" id="graduation_year" class="form-control" readonly>
                                    </div>

                                </div>
                            </div>
                        </div>

                        {{-- PENGALAMAN --}}
                        <div class="card">

                            <div class="card-header-leave">
                                <h4>Pengalaman</h4>
                            </div>

                            <div class="card-body">

                                <div class="employee-data">

                                    <div class="form-employee">
                                        <label>Bidang</label>
                                        <input type="text" id="experience_field" class="form-control" readonly>
                                    </div>

                                    <div class="form-employee">
                                        <label>Nama Perusahaan</label>
                                        <input type="text" id="company_name" class="form-control" readonly>
                                    </div>

                                    <div class="form-employee">

                                        <label>Tanggal</label>

                                        <div class="experience-date">

                                            <input type="date"
                                                   id="experience_start_date"
                                                   class="form-control"
                                                   readonly>

                                            <input type="date"
                                                   id="experience_end_date"
                                                   class="form-control"
                                                   readonly>

                                        </div>

                                    </div>

                                </div>
                            </div>
                        </div>

                        <div class="overtime-button">
                            <a href="{{ route('data-employees-director') }}"
                               class="btn btn-light">
                                Kembali
                            </a>
                        </div>

                    </form>

                </div>
            </div>

        </div>

    </section>
</div>
@endsection

@push('customScript')
    <script src="{{ asset('js/data-master/manage-employee/employee-details.js') }}"></script>
@endpush
