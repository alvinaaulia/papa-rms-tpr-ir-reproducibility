@extends('layouts.app-director')

@section('title', 'Daftar Manajemen Task')

@push('style')
    <link rel="stylesheet" href="{{ asset('css/task-management.css') }}">
@endpush

@section('main')
    <div class="main-content task-management-page" data-api-prefix="director" data-project-id="{{ $projectId ?? '' }}" data-projects-url="/api/director/projects" data-employees-url-template="/api/director/projects/{id}/employees-for-task">
        <section class="section">
            <div class="section-header">
                <h1>Daftar Manajemen Task</h1>
                <div class="section-header-breadcrumb">
                    <div class="breadcrumb-item active"><a href="{{ route('dashboard-PM') }}">Dashboard</a></div>
                    <div class="breadcrumb-item"><a href="{{ route('projects-pm') }}">Proyek</a></div>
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
                                    <thead><tr><th style="width:32px"></th><th>Name</th><th>Assignee</th><th>Due Date</th><th>Priority</th></tr></thead>
                                    <tbody class="task-list-body"></tbody>
                                </table>
                            </div>
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/project/pm/task-board-list.js') }}"></script>
@endpush
