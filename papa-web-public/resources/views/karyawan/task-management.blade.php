@extends('layouts.app')

@section('title', 'Daftar Manajemen Task')

@php
    $isPm = $isProjectManager ?? false;
    $taskApiRole = $isPm ? 'pm' : 'karyawan';
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/task-management.css') }}">
@endpush

@section('main')
    <div
        class="main-content task-management-page"
        data-api-prefix="{{ $taskApiRole }}"
        data-project-id="{{ $projectId ?? '' }}"
        data-projects-url="/api/{{ $taskApiRole }}/projects"
        data-employees-url-template="/api/{{ $taskApiRole }}/projects/{id}/employees-for-task"
        data-projects-page-url="{{ route('projects-employee') }}"
    >
        <section class="section">
            <div class="section-header">
                <h1>Daftar Manajemen Task</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-employee') }}">Dashboard</a></div>
                    <div class="breadcrumb-item"><a href="{{ route('projects-employee') }}">Proyek</a></div>
                    <div class="breadcrumb-item">Task</div>
                </div>
            </div>
            <div class="section-body">
                <div class="task-header-card card shadow-sm mb-4">
                    <div class="card-body d-flex flex-column align-items-start">
                        <div class="task-header-info">
                            <div class="d-flex align-items-center mb-2">
                                <select id="projectSelect" class="form-control form-control-lg border-0 font-weight-bold p-0" style="max-width: 220px; display: none;">
                                    <option value="">Pilih Proyek</option>
                                </select>
                                <h2 id="projectNameDisplay" class="task-project-title mb-0 font-weight-bold" style="display: none;"></h2>
                                <span class="task-project-status ml-3" id="projectStatusBadge">
                                    <span class="status-dot"></span>
                                    <span id="projectStatusText">-</span>
                                </span>
                            </div>
                        </div>
                        <div class="task-header-actions d-flex align-items-center mt-2" id="taskHeaderActions">
                            <div class="assigned-group d-flex align-items-center mr-3">
                                <span class="assigned-label mr-2">Assigned To Project</span>
                                <div class="avatar-stack" id="assignedAvatars"></div>
                            </div>
                            @if($isPm)
                                <a href="#" class="btn btn-sm btn-primary btn-header mr-2" id="btnAssignMember" data-toggle="modal" data-target="#assignMemberModal">
                                    <i class="fas fa-user-plus mr-1"></i> Assign Member
                                </a>
                                <a href="#" class="btn btn-sm btn-primary btn-header mr-2" id="btnAddTask">
                                    <i class="fas fa-plus mr-1"></i> Add Task
                                </a>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="task-view-toggle card shadow-sm mb-4">
                    <div class="card-body d-flex flex-wrap justify-content-between align-items-center">
                        <div class="task-view-tabs nav nav-pills mb-2 mb-md-0">
                            <a href="#" class="nav-link active" data-view="board">Board</a>
                            <a href="#" class="nav-link" data-view="list">List</a>
                        </div>
                        <div class="task-view-filters d-flex flex-wrap align-items-center">
                            <div class="input-group input-group-sm mr-2 mb-2 mb-md-0" style="width: 220px;">
                                <div class="input-group-prepend">
                                    <span class="input-group-text bg-white border-right-0"><i class="fas fa-search text-muted"></i></span>
                                </div>
                                <input type="text" class="form-control border-left-0" placeholder="Search task..." id="taskSearchInput">
                            </div>
                        </div>
                    </div>
                </div>

                @if($isPm)
                    <div class="alert alert-light border task-pm-hint mb-4" role="alert">
                        <div class="d-flex flex-wrap align-items-start">
                            <i class="fas fa-info-circle text-primary mt-1 mr-2"></i>
                            <div class="small text-muted flex-grow-1">
                                <strong class="text-dark d-block mb-1">Anda Project Manager di proyek ini</strong>
                                Anda dapat mengelola anggota, task, penugasan, dan memvalidasi task ke <strong>Done</strong> (dari <strong>In Review</strong>).
                                <span class="d-block mt-2"><strong class="text-dark">Penugasan:</strong> di <strong>Board</strong> klik <strong>Assign</strong>; di <strong>List</strong> ikon user-plus pada kolom assignee.</span>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="task-board-view" data-view-panel="board">
                    <div class="task-board-wrapper">
                        @foreach(['todo'=>'To Do','in_progress'=>'In Progress','review'=>'In Review','done'=>'Done'] as $status => $label)
                        <div class="task-column" data-status="{{ $status }}">
                            <div class="task-column-header">
                                <div class="d-flex align-items-center">
                                    <span class="status-dot status-dot-{{ $status === 'todo' ? 'purple' : ($status === 'in_progress' ? 'yellow' : ($status === 'review' ? 'orange' : 'green')) }} mr-2"></span>
                                    <span class="task-column-title">{{ $label }}</span>
                                    <span class="task-column-count ml-2" data-count="{{ $status }}">0</span>
                                </div>
                                <button class="btn btn-sm btn-link btn-add-card" data-status="{{ $status }}"><i class="fas fa-plus"></i></button>
                            </div>
                            <div class="task-column-body task-dropzone" data-column="{{ $status }}"></div>
                        </div>
                        @endforeach
                    </div>
                </div>

                <div class="task-list-view d-none" data-view-panel="list">
                    <div class="task-list-wrapper" id="taskListWrapper">
                        @foreach(['todo'=>'To Do','in_progress'=>'In Progress','review'=>'In Review','done'=>'Done'] as $status => $label)
                        <div class="task-list-group" data-list-status="{{ $status }}">
                            <div class="task-list-group-header">
                                <span class="status-dot status-dot-{{ $status === 'todo' ? 'purple' : ($status === 'in_progress' ? 'yellow' : ($status === 'review' ? 'orange' : 'green')) }} mr-2"></span>
                                <span class="task-list-group-title">{{ $label }}</span>
                            </div>
                            <div class="table-responsive">
                                <table class="table task-table mb-0" data-list-group="{{ $status }}">
                                    <thead>
                                        <tr>
                                            <th style="width:32px"></th>
                                            <th>Name</th>
                                            <th>Assignee</th>
                                            <th>Due Date</th>
                                            <th>Priority</th>
                                            @if($isPm)
                                                <th class="text-right task-row-actions-cell" style="width:70px"></th>
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody class="task-list-body"></tbody>
                                </table>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        @if($isPm)
            <div class="modal fade" id="addTaskModal" tabindex="-1" role="dialog" aria-labelledby="addTaskModalTitle" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="addTaskModalTitle">Tambah Task</h5>
                            <button type="button" class="close" data-dismiss="modal">&times;</button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" id="addTaskProjectId">
                            <input type="hidden" id="addTaskIsBug" value="0">
                            <input type="hidden" id="addTaskSourceTaskId" value="">
                            <p class="small text-muted d-none mb-3" id="addTaskBugHint">Task bug memakai bobot dan prioritas skor <strong>0</strong> (sistem) dan tidak masuk perhitungan kinerja.</p>
                            <div class="form-group">
                                <label>Nama Task</label>
                                <input type="text" class="form-control" id="addTaskName" placeholder="Nama task" required>
                            </div>
                            <div class="form-group">
                                <label>Deskripsi</label>
                                <textarea class="form-control" id="addTaskDesc" rows="2" placeholder="Deskripsi task"></textarea>
                            </div>
                            <div class="row" id="addTaskScoringRow">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Bobot (Weight)</label>
                                        <select class="form-control" id="addTaskWeight">
                                            <option value="">Pilih bobot</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Prioritas</label>
                                        <select class="form-control" id="addTaskPriority">
                                            <option value="">Pilih prioritas</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Deadline</label>
                                <input type="date" class="form-control" id="addTaskDeadline">
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                            <button type="button" class="btn btn-primary btn-header" id="btnSubmitAddTask">
                                <i class="fas fa-plus mr-1"></i> Buat Task
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="editTaskModal" tabindex="-1" role="dialog" aria-labelledby="editTaskModalTitle" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Edit Task</h5>
                            <button type="button" class="close" data-dismiss="modal">&times;</button>
                        </div>
                        <div class="modal-body">
                            <input type="hidden" id="editTaskId">
                            <div class="form-group">
                                <label>Nama Task</label>
                                <input type="text" class="form-control" id="editTaskName" placeholder="Nama task" required>
                            </div>
                            <div class="form-group">
                                <label>Deskripsi</label>
                                <textarea class="form-control" id="editTaskDesc" rows="2" placeholder="Deskripsi task"></textarea>
                            </div>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Bobot (Weight)</label>
                                        <select class="form-control" id="editTaskWeight">
                                            <option value="">Pilih bobot</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>Prioritas</label>
                                        <select class="form-control" id="editTaskPriority">
                                            <option value="">Pilih prioritas</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Deadline</label>
                                <input type="date" class="form-control" id="editTaskDeadline">
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                            <button type="button" class="btn btn-primary btn-header" id="btnSubmitEditTask">
                                <i class="fas fa-save mr-1"></i> Simpan
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="assignMemberModal" tabindex="-1" role="dialog" aria-labelledby="assignMemberModalTitle" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
                    <div class="modal-content">
                        <div class="modal-header border-0 pb-0">
                            <h5 class="modal-title font-weight-600" id="assignMemberModalTitle">Assign Member ke Proyek</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body pt-0">
                            <p class="mb-3 text-muted">
                                Pilih karyawan untuk ditambahkan sebagai anggota proyek ini.
                            </p>
                            <div class="form-group mb-3">
                                <label class="form-label">Cari karyawan</label>
                                <div class="input-group">
                                    <input type="text" class="form-control" id="assignMemberSearch" placeholder="Cari nama atau email karyawan">
                                </div>
                            </div>
                            <div class="mb-2 font-weight-600">Karyawan</div>
                            <div id="assignMemberList" class="list-group member-list"></div>
                        </div>
                        <div class="modal-footer border-0 justify-content-end">
                            <button type="button" class="btn member-close-btn" data-dismiss="modal">Tutup</button>
                        </div>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="taskConfirmModal" tabindex="-1" role="dialog" aria-labelledby="taskConfirmModalTitle" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered" role="document">
                    <div class="modal-content">
                        <div class="modal-header border-0 pb-0">
                            <h5 class="modal-title font-weight-600" id="taskConfirmModalTitle">Konfirmasi</h5>
                            <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">
                                <span aria-hidden="true">&times;</span>
                            </button>
                        </div>
                        <div class="modal-body pt-2" id="taskConfirmModalBody"></div>
                        <div class="modal-footer border-0 pt-0">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal" id="taskConfirmModalCancelBtn">Batal</button>
                            <button type="button" class="btn btn-primary" id="taskConfirmModalConfirmBtn">Ya</button>
                        </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/project/pm/task-board-list.js') }}"></script>
@endpush
