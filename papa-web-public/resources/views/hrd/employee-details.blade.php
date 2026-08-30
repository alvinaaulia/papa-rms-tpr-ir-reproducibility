@extends('layouts.app-hrd')

@section('title', 'Rincian Data Karyawan')

@push('customStyle')
    <link rel="stylesheet" href="{{ asset('css/custom.css') }}">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    <style>
        .loading-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.8);
            display: flex;
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }

        .spinner-border {
            width: 2rem;
            height: 2rem;
        }

        .visually-hidden {
            position: absolute;
            width: 1px;
            height: 1px;
            padding: 0;
            margin: -1px;
            overflow: hidden;
            clip: rect(0, 0, 0, 0);
            white-space: nowrap;
            border: 0;
        }
    </style>
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Rincian Data Karyawan</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('data-employees-hrd') }}">Data Karyawan</a></div>
                    <div class="breadcrumb-item">Rincian Data Karyawan</div>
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
                            <!-- Data Karyawan -->
                            <div class="card">
                                <div class="card-header-leave">
                                    <h4>Data Karyawan</h4>
                                </div>
                                <div class="card-body">
                                    <div class="employee-data">
                                        <div class="form-employee">
                                            <label>NIP</label>
                                            <input type="text" class="form-control" placeholder="NIP" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>Nama Karyawan</label>
                                            <input type="text" class="form-control" placeholder="Nama Karyawan" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>Email</label>
                                            <input type="text" class="form-control" placeholder="Email" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>Jenis Karyawan</label>
                                            <input type="text" class="form-control" placeholder="Jenis Karyawan"
                                                readonly>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Form Data Karyawan -->
                            <div class="card">
                                <div class="card-header-leave">
                                    <h4>Form Data Karyawan</h4>
                                </div>
                                <div class="card-body">
                                    <div class="employee-data">
                                        <div class="form-employee">
                                            <label>Jenis Kelamin</label>
                                            <input type="text" class="form-control" placeholder="Jenis Kelamin" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>Tempat Lahir</label>
                                            <input type="text" class="form-control" placeholder="Tempat Lahir" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>Tanggal Lahir</label>
                                            <input type="date" class="form-control" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>NIK</label>
                                            <input type="text" class="form-control" placeholder="NIK" readonly>
                                        </div>
                                    </div>
                                    <div class="employee-data-wrapper">
                                        <div class="employee-data" style="width: 26%;">
                                            <div class="form-employee employee-address" style="padding: 0;">
                                                <label>Alamat</label>
                                                <textarea name="address" class="form-control" readonly></textarea>
                                            </div>
                                        </div>
                                        <div class="second-wrapper" style="width: 74%;">
                                            <div class="employee-data" style="padding: 1rem 1rem 1rem 0;">
                                                <div class="form-employee">
                                                    <label>Kecamatan</label>
                                                    <input type="text" class="form-control" placeholder="Kecamatan"
                                                        readonly>
                                                </div>
                                                <div class="form-employee">
                                                    <label>Kabupaten</label>
                                                    <input type="text" class="form-control" placeholder="Kabupaten"
                                                        readonly>
                                                </div>
                                                <div class="form-employee">
                                                    <label>Provinsi</label>
                                                    <input type="text" class="form-control" placeholder="Provinsi"
                                                        readonly>
                                                </div>
                                            </div>
                                            <div class="employee-data" style="padding: 1rem 1rem 1rem 0;">
                                                <div class="form-employee">
                                                    <label>No Telepon</label>
                                                    <input type="text" class="form-control" placeholder="No Telepon"
                                                        readonly>
                                                </div>
                                                <div class="form-employee">
                                                    <label>Foto</label>
                                                    <input type="file" class="form-control" readonly>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Pendidikan Terakhir -->
                            <div class="card">
                                <div class="card-header-leave">
                                    <h4>Pendidikan Terakhir</h4>
                                </div>
                                <div class="card-body">
                                    <div class="employee-data">
                                        <div class="form-employee">
                                            <label>Jurusan</label>
                                            <input type="text" class="form-control" placeholder="Jurusan" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>Instansi</label>
                                            <input type="text" class="form-control" placeholder="Instansi" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>Tahun Lulus</label>
                                            <input type="text" class="form-control" placeholder="Tahun Lulus"
                                                readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>File Ijazah</label>
                                            <input type="file" class="form-control" readonly>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Pengalaman -->
                            <div class="card">
                                <div class="card-header-leave">
                                    <h4>Pengalaman</h4>
                                </div>
                                <div class="card-body">
                                    <div class="employee-data">
                                        <div class="form-employee">
                                            <label>Bidang</label>
                                            <input type="text" class="form-control" placeholder="Bidang" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>Perusahaan</label>
                                            <input type="text" class="form-control" placeholder="Nama Perusahaan"
                                                readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>Tanggal</label>
                                            <div class="experience-date">
                                                <input type="date" class="form-control" readonly>
                                                <input type="date" class="form-control" readonly>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Kelengkapan Dokumen -->
                            <div class="card">
                                <div class="card-header-leave">
                                    <h4>Kelengkapan Dokumen</h4>
                                </div>
                                <div class="card-body">
                                    <div class="employee-data">
                                        <div class="form-employee">
                                            <label>Nama Dokumen</label>
                                            <input type="text" class="form-control" value="Ijazah SMK" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>Jenis Dokumen</label>
                                            <input type="text" class="form-control" value="Ijazah" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>File</label>
                                            <input type="file" class="form-control" readonly>
                                        </div>
                                    </div>
                                    <div class="employee-data">
                                        <div class="form-employee">
                                            <label>Nama Dokumen</label>
                                            <input type="text" class="form-control" value="KTP" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>Jenis Dokumen</label>
                                            <input type="text" class="form-control" value="KTP" readonly>
                                        </div>
                                        <div class="form-employee">
                                            <label>File</label>
                                            <input type="file" class="form-control" readonly>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="overtime-button">
                                <a href="{{ route('data-employees-hrd') }}" class="btn btn-light">Kembali</a>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('customScript')
    <!-- Load JavaScript untuk employee detail -->
    <script src="{{ asset('js/data-master/manage-employee/employee-details.js') }}"></script>
@endpush
