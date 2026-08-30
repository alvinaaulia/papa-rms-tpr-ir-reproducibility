@extends('layouts.app-hrd')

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
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-employee') }}">Dashboard</a></div>
                    <div class="breadcrumb-item">Proyek</div>
                </div>
            </div>

            <div class="section-body">
                <div class="mb-4">
                    <!-- <h2 class="h5 mb-1">Daftar Proyek yang Ditugaskan</h2>
                                <p class="text-muted mb-0">
                                    Lihat proyek yang sedang atau sudah Anda kerjakan bersama tim.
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
@endsection

@push('scripts')
    <script src="{{ asset('js/project/hrd/list.js') }}"></script>
@endpush
