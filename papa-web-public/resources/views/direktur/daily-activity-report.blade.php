@extends('layouts.app-director')

@section('title', 'Laporan Kegiatan Harian')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/director/daily-activity-report.css') }}">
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

        .select2-container--default .select2-selection--single .select2-selection__clear {
            margin-right: 50px !important;
            margin-top: 9px !important;
            top: 2px !important;
        }

        .select2-selection--multiple {
            border: 1.5px solid #D51C48 !important;
            border-radius: 4px;
            height: auto !important;
            display: flex !important;
            align-items: center !important;
        }

        .select2-selection__rendered {
            padding-left: 8px !important;
            padding-top: 4px !important;
            padding-bottom: 4px !important;
        }

        .select2-search__field {
            margin-top: 0 !important;
            margin-bottom: 0 !important;
        }

        .select2-selection__choice {
            padding: 0 20px !important;
        }

        /* Loading state untuk tombol cetak */
        .btn-loading {
            position: relative;
        }

        .btn-loading .btn-text {
            visibility: hidden;
        }

        .btn-loading .spinner-border {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }
    </style>
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header">
                <h1>Laporan Kegiatan Harian</h1>
            </div>

            <div class="section-body">
                <h2 class="section-title-print-report-pm">Laporan kegiatan harian</h2>
                <p class="section-lead-print-report-pm">Laporan kegiatan harian kamu</p>

                <div class="card shadow-sm">
                    <div class="card-body">
                        <!-- Form untuk filter laporan -->
                        <form id="reportForm">
                            @csrf
                            <div class="row mb-3">
                                <div class="col-md-6 mb-3">
                                    @include('shared.presence-employee-select', [
                                        'selectId' => 'activityEmployee',
                                        'selectName' => 'employee_id',
                                        'employeesUrl' => '/api/data-master/users',
                                    ])
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="activityProject" class="form-label fw-semibold">Projek</label>
                                    <select name="project_id" class="form-control custom-select select2"
                                        id="activityProject">
                                        <option value="">Pilih Project</option>
                                        <!-- Options akan diisi via JavaScript -->
                                    </select>
                                </div>
                            </div>

                            <div class="row mb-4">
                                <div class="col-md-6 mb-3">
                                    <label for="startDate" class="form-label fw-semibold">Tanggal Mulai</label>
                                    <input type="date" name="start_date" id="startDate"
                                        class="form-control border-danger" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="endDate" class="form-label fw-semibold">Tanggal Selesai</label>
                                    <input type="date" name="end_date" id="endDate" class="form-control border-danger"
                                        required>
                                </div>
                            </div>

                            <div class="d-flex justify-content-end">
                                <!-- Tombol cetak dengan JavaScript -->
                                <button type="button" id="generatePdfBtn" class="btn btn-filter">
                                    <span class="btn-text">Cetak</span>
                                    <div class="spinner-border spinner-border-sm d-none" role="status"></div>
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
    <!-- Load JavaScript untuk daily activity report -->
    <script src="{{ asset('js/daily-activity-report/'.$role.'/daily-activity-report.js') }}"></script>

    <script>
        $(function() {
            $('#activityProject').select2({
                width: '100%',
                placeholder: 'Pilih Project',
                allowClear: true
            });
        });
    </script>
    <script src="{{ asset('library/simpleweather/jquery.simpleWeather.min.js') }}"></script>
    <script src="{{ asset('library/chart.js/dist/Chart.min.js') }}"></script>
    <script src="{{ asset('library/jqvmap/dist/jquery.vmap.min.js') }}"></script>
    <script src="{{ asset('library/jqvmap/dist/maps/jquery.vmap.world.js') }}"></script>
    <script src="{{ asset('library/summernote/dist/summernote-bs4.min.js') }}"></script>
    <script src="{{ asset('library/chocolat/dist/js/jquery.chocolat.min.js') }}"></script>
    <script src="{{ asset('library/bootstrap-daterangepicker/daterangepicker.js') }}"></script>
    <script src="{{ asset('library/select2/dist/js/select2.min.js') }}"></script>
@endpush
