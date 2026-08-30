@extends('layouts.app-pm')

@section('title', 'Daftar Manajemen Proyek')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/project-management.css') }}">
@endpush

@section('main')
    <div class="main-content project-management-page">
        <section class="section">
            <div class="section-header">
                <h1>Daftar Manajemen Proyek</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-PM') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Proyek</div>
                </div>
            </div>

            <div class="section-body">
                <div class="d-flex justify-content-end mb-4">
                    <button type="button" class="btn btn-add-project text-white" id="btn-open-add-member"
                        data-toggle="modal" data-target="#addMemberModal">
                        <i class="fas fa-user-plus mr-1"></i> Tambah Anggota
                    </button>
                </div>

                <div class="mb-4">
                    <!-- <h2 class="h5 mb-1">Daftar Proyek yang Ditugaskan</h2>
                        <p class="text-muted mb-0">
                            Lihat daftar proyek di mana Anda menjadi Project Manager maupun anggota tim.
                        </p> -->
                </div>

                <div class="card card-project shadow-sm">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
                            <div class="d-flex align-items-center">
                                <span class="filter-label mr-2">Show</span>
                                <select class="form-control form-control-sm mr-2" style="width: 70px;">
                                    <option>10</option>
                                    <option>25</option>
                                    <option>50</option>
                                </select>
                                <span class="filter-label">entries</span>
                            </div>

                            <div class="d-flex align-items-center">
                                <span class="filter-label mr-2">Urutkan dari</span>
                                <select class="form-control form-control-sm mr-3" style="width: 120px;">
                                    <option>Terbaru</option>
                                    <option>Terlama</option>
                                </select>

                                <div class="input-group input-group-sm" style="width: 220px;">
                                    <div class="input-group-prepend">
                                        <span class="input-group-text bg-white border-right-0">
                                            <i class="fas fa-search text-muted"></i>
                                        </span>
                                    </div>
                                    <input type="text" class="form-control border-left-0" placeholder="Search...">
                                </div>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-project mt-3 mb-0">
                                <thead>
                                    <tr>
                                        <th>Nama</th>
                                        <th>Status</th>
                                        <th>Project Manager</th>
                                        <th>Anggota</th>
                                        <th>Tanggal</th>
                                        <th style="width: 180px;">Progres</th>
                                        <th class="text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {{-- Diisi via JavaScript --}}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
    {{-- Modal Tambah Anggota Proyek --}}
    <div class="modal fade" id="addMemberModal" tabindex="-1" role="dialog" aria-labelledby="addMemberModalTitle"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title font-weight-600" id="addMemberModalTitle">Tambah Anggota ke Proyek</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body pt-0">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <p class="mb-0 text-muted" id="addMemberProjectLabel">
                            Pilih proyek dan karyawan untuk ditambahkan sebagai anggota tim.
                        </p>
                        <a href="#" class="small text-muted" data-dismiss="modal">Kembali</a>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Proyek</label>
                        <select class="form-control" id="memberProjectSelect">
                            <option value="">Pilih proyek</option>
                        </select>
                    </div>

                    <div class="form-group mb-3">
                        <label class="form-label">Cari karyawan</label>
                        <div class="input-group">
                            <input type="text" class="form-control" id="memberSearch"
                                placeholder="Cari nama atau email karyawan">
                        </div>
                    </div>

                    <div class="mb-2 font-weight-600">Karyawan</div>
                    <div id="memberList" class="list-group member-list">
                        {{-- Diisi via JavaScript --}}
                    </div>
                </div>
                <div class="modal-footer border-0 justify-content-end">
                    <button type="button" class="btn member-close-btn" data-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/project/pm/list.js') }}"></script>
@endpush
