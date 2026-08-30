@extends('layouts.app-director')

@section('title', 'Daftar Manajemen Proyek')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/project-management.css') }}">
    <link rel="stylesheet" href="{{ asset('css/director/add-project.css') }}">
@endpush


@section('main')
<div class="main-content project-management-page">
    <section class="section">

        <div class="section-header">
            <h1>Daftar Manajemen Proyek</h1>
            <div class="section-header-breadcrumb">
                <div class="breadcrumb-item active">
                    <a href="{{ route('dashboard-director') }}">Dashboard</a>
                </div>
                <div class="breadcrumb-item">Proyek</div>
            </div>
        </div>

        <div class="section-body">

            <!-- Top Action -->
            <div class="d-flex justify-content-end mb-4">
                <a href="{{ route('add-project-director') }}" data-toggle="modal" data-target="#addActivityModal" class="btn btn-add-project text-white">
                    <i class="fas fa-plus mr-1"></i> Tambah Proyek
                </a>
            </div>

            <div class="card card-project shadow-sm">
                <div class="card-body">

                <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">

                    <!-- Show Entries -->
                    <div class="d-flex align-items-center">
                        <span class="filter-label mr-2">Show</span>
                        <select class="form-control custom-select-sm mr-2" style="width: 70px;">
                            <option>10</option>
                            <option>25</option>
                            <option>50</option>
                        </select>
                        <span class="filter-label">entries</span>
                    </div>

                    <!-- Sort & Search -->
                    <div class="d-flex align-items-center">

                        <span class="filter-label mr-2">Urutkan dari</span>
                        <select class="form-control custom-select-sm mr-3" style="width: 110px;">
                            <option>Terbaru</option>
                            <option>Terlama</option>
                        </select>

                        <div class="search-wrapper">
                            <input type="text"
                                class="form-control custom-input-sm"
                                placeholder="Search">
                            <i class="fas fa-search"></i>
                        </div>
                    </div>

                    <!-- Table -->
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
                                    <th class="text-right" style="min-width: 140px;">Action</th>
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
<div class="modal fade" id="addActivityModal" tabindex="-1" role="dialog" aria-labelledby="addActivityModalTitle"
        aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="addActivityModalTitle">Tambah Proyek</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="form-description mb-3">
                        <p class="description-text mb-0">Lengkapi form berikut untuk membuat proyek baru.</p>
                    </div>
                    <form id="projectForm">
                        <div class="form-group">
                            <label for="project_name" class="form-label">Nama Proyek</label>
                            <input type="text" class="form-control" id="project_name" name="name"
                                placeholder="Masukkan nama proyek">
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label for="project_start_date" class="form-label">Tanggal Mulai</label>
                                <input type="date" class="form-control" id="project_start_date" name="start_date">
                            </div>
                            <div class="form-group col-md-6">
                                <label for="project_end_date" class="form-label">Tanggal Selesai</label>
                                <input type="date" class="form-control" id="project_end_date" name="end_date">
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="project_manager" class="form-label">Project Manager</label>
                            <select class="form-control select2" id="project_manager" name="id_project_manager" style="width: 100%;">
                                <option value="" selected disabled>Pilih karyawan sebagai Project Manager</option>
                                {{-- opsi akan diisi melalui JS dari endpoint API director/employees-for-pm --}}
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer justify-content-end">
                    <button type="button" class="btn btn-danger" data-dismiss="modal"
                        style="width: 5.5rem"><i class="fas fa-xmark"></i> Batal</button>
                    <button type="button" class="btn btn-primary" id="btn-save-project"
                        style="width: 6rem"><i class="fas fa-plus"></i> Tambah</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="editProjectManagerModal" tabindex="-1" role="dialog"
        aria-labelledby="editProjectManagerModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editProjectManagerModalTitle">Ubah Project Manager</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small mb-3" id="edit-pm-project-label"></p>
                    <form id="editProjectManagerForm">
                        <input type="hidden" id="edit_pm_project_id" name="id_project">
                        <div class="form-group mb-0">
                            <label for="edit_project_manager" class="form-label">Project Manager</label>
                            <select class="form-control select2" id="edit_project_manager" name="id_project_manager"
                                style="width: 100%;">
                                <option value="" disabled selected>Pilih karyawan sebagai Project Manager</option>
                            </select>
                        </div>
                    </form>
                </div>
                <div class="modal-footer justify-content-end">
                    <button type="button" class="btn btn-danger" data-dismiss="modal" style="width: 5.5rem">
                        <i class="fas fa-xmark"></i> Batal
                    </button>
                    <button type="button" class="btn btn-primary" id="btn-save-edit-pm" style="width: 6rem">
                        <i class="fas fa-save"></i> Simpan
                    </button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('library/simpleweather/jquery.simpleWeather.min.js') }}"></script>
    <script src="{{ asset('library/chart.js/dist/Chart.min.js') }}"></script>
    <script src="{{ asset('library/jqvmap/dist/jquery.vmap.min.js') }}"></script>
    <script src="{{ asset('library/jqvmap/dist/maps/jquery.vmap.world.js') }}"></script>
    <script src="{{ asset('library/summernote/dist/summernote-bs4.min.js') }}"></script>
    <script src="{{ asset('library/chocolat/dist/js/jquery.chocolat.min.js') }}"></script>

    <script src="{{ asset('js/project/director/list.js') }}"></script>
    <script>
        $(document).ready(function () {
            const $addModal = $('#addActivityModal');
            const $editModal = $('#editProjectManagerModal');
            const $pmSelect = $('#project_manager');
            const $editPmSelect = $('#edit_project_manager');

            if ($pmSelect.length) {
                $pmSelect.select2({
                    dropdownParent: $addModal,
                    width: '100%',
                    placeholder: 'Pilih karyawan sebagai Project Manager',
                    allowClear: true
                });
            }

            if ($editPmSelect.length) {
                $editPmSelect.select2({
                    dropdownParent: $editModal,
                    width: '100%',
                    placeholder: 'Pilih karyawan sebagai Project Manager',
                    allowClear: true
                });
            }
        });
    </script>

@endpush