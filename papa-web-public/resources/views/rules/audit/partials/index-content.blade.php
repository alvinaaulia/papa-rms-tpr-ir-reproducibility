@php
    use App\Support\AuditTrailPresenter;

    $indexUrl = route($indexRouteName);
    $exportUrl = route(
        $indexRouteName,
        array_merge(request()->except(['page', 'export']), ['export' => 'csv']),
    );
    $refreshUrl = request()->fullUrl();
    $dateRangeLabel =
        \Carbon\Carbon::parse($filters['date_from'])->format('d/m/Y') .
        ' - ' .
        \Carbon\Carbon::parse($filters['date_to'])->format('d/m/Y');

    $currentPage = $logs->currentPage();
    $lastPage = $logs->lastPage();
    $pageCandidates = [1, $lastPage];
    for ($page = max(1, $currentPage - 1); $page <= min($lastPage, $currentPage + 1); $page++) {
        $pageCandidates[] = $page;
    }
    $paginationPages = collect($pageCandidates)->unique()->sort()->values();
@endphp

<div class="main-content audit-page">
    <section class="section">
        <div class="section-header audit-page-heading">
            <div>
                <h1>Audit Logs</h1>
                <p>Memantau catatan kronologis pengelolaan aturan, komponen, approval, dan eksekusi payroll.</p>
            </div>

            <div class="audit-heading-actions">
                <a href="{{ $exportUrl }}" class="audit-button audit-button-secondary">
                    <i class="fas fa-download" aria-hidden="true"></i>
                    <span>Export</span>
                </a>
                <a href="{{ $refreshUrl }}" class="audit-button audit-button-primary" data-audit-refresh>
                    <i class="fas fa-rotate" aria-hidden="true"></i>
                    <span>Refresh</span>
                </a>
            </div>
        </div>

        <div class="audit-workspace">
            <div class="audit-workspace-title">
                <div>
                    <h2>Audit Logs</h2>
                    <p>Mencatat perubahan rules, komponen, approval, dan eksekusi.</p>
                </div>
            </div>

            <form method="GET" action="{{ $indexUrl }}" class="audit-filter-form" id="auditFilterForm">
                <div class="audit-filter-grid">
                    <div class="audit-filter-field">
                        <label for="auditEventType">Event Type</label>
                        <select
                            id="auditEventType"
                            name="event_type"
                            data-audit-auto-submit
                            data-audit-select2
                            data-placeholder="All Events"
                        >
                            <option value="">All Events</option>
                            @foreach ($actionTypes as $actionType)
                                <option value="{{ $actionType }}" @selected($filters['event_type'] === $actionType)>
                                    {{ AuditTrailPresenter::actionLabel($actionType) }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="audit-filter-field">
                        <label for="auditEntityType">Entity Type</label>
                        <select
                            id="auditEntityType"
                            name="entity_type"
                            data-audit-auto-submit
                            data-audit-select2
                            data-placeholder="All Types"
                        >
                            <option value="">All Types</option>
                            @foreach ($entityTypes as $entityType => $entityLabel)
                                <option value="{{ $entityType }}" @selected($filters['entity_type'] === $entityType)>
                                    {{ $entityLabel }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="audit-filter-field">
                        <label for="auditUser">User</label>
                        <div class="audit-input-with-icon">
                            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                            <select
                                id="auditUser"
                                name="user_id"
                                data-audit-auto-submit
                                data-audit-select2
                                data-placeholder="Search user..."
                            >
                                <option value="">Search user...</option>
                                @foreach ($users as $user)
                                    <option value="{{ $user->id }}" @selected($filters['user_id'] === (string) $user->id)>
                                        {{ $user->name }} - {{ $user->role_display }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="audit-filter-field">
                        <label for="auditDateRange">Date Range</label>
                        <div class="audit-input-with-icon">
                            <i class="far fa-calendar" aria-hidden="true"></i>
                            <input
                                id="auditDateRange"
                                type="text"
                                value="{{ $dateRangeLabel }}"
                                autocomplete="off"
                                aria-label="Pilih rentang tanggal audit"
                            >
                        </div>
                        <input type="hidden" name="date_from" id="auditDateFrom" value="{{ $filters['date_from'] }}">
                        <input type="hidden" name="date_to" id="auditDateTo" value="{{ $filters['date_to'] }}">
                    </div>

                    <div class="audit-filter-field">
                        <label for="auditKeyword">Keyword</label>
                        <div class="audit-input-with-icon">
                            <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                            <input
                                id="auditKeyword"
                                type="search"
                                name="keyword"
                                value="{{ $filters['keyword'] }}"
                                placeholder="Search description..."
                            >
                        </div>
                    </div>
                </div>

                <button type="submit" class="sr-only">Terapkan filter</button>

                <div class="audit-filter-footer">
                    <a href="{{ $indexUrl }}" class="audit-reset-link">
                        <i class="fas fa-rotate-left" aria-hidden="true"></i>
                        Reset Filters
                    </a>
                    <span>Showing {{ number_format($logs->total()) }} results</span>
                </div>
            </form>

            <div class="audit-table-wrap">
                <table class="audit-table">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>User</th>
                            <th>Event Type</th>
                            <th>Entity Type</th>
                            <th>Entity ID</th>
                            <th>Deskripsi</th>
                            <th>IP Address</th>
                            <th class="audit-action-column">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            @php
                                $timestamp = $log->action_date ?? $log->created_at;
                                $userName = $log->user?->name ?? 'System';
                                $userRole = $log->user?->role_display ?? 'System';
                                $description =
                                    trim((string) $log->notes) !== ''
                                        ? $log->notes
                                        : AuditTrailPresenter::actionLabel($log->action_type);
                            @endphp
                            <tr>
                                <td class="audit-time-cell">
                                    <strong>{{ $timestamp?->format('Y-m-d H:i:s') ?? '-' }}</strong>
                                    <span>{{ $timestamp?->diffForHumans() ?? '-' }}</span>
                                </td>
                                <td>
                                    <div class="audit-user">
                                        <span class="audit-avatar {{ AuditTrailPresenter::avatarClass($userName) }}">
                                            {{ AuditTrailPresenter::initials($userName) }}
                                        </span>
                                        <span class="audit-user-copy">
                                            <strong>{{ $userName }}</strong>
                                            <small>{{ $userRole }}</small>
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <span class="audit-event {{ AuditTrailPresenter::badgeClass($log->action_type) }}">
                                        {{ $log->action_type }}
                                    </span>
                                </td>
                                <td>
                                    <span class="audit-entity-type">
                                        {{ AuditTrailPresenter::entityTypeLabel($log->action_type) }}
                                    </span>
                                </td>
                                <td>
                                    <span class="audit-entity-id">{{ AuditTrailPresenter::entityId($log) }}</span>
                                </td>
                                <td class="audit-description-cell">
                                    {{ $description }}
                                    @if ($log->ruleVersion?->rule?->name)
                                        <small>
                                            {{ $log->ruleVersion->rule->name }}
                                            @if ($log->ruleVersion?->version)
                                                &middot; v{{ $log->ruleVersion->version }}
                                            @endif
                                        </small>
                                    @endif
                                </td>
                                <td><span class="audit-ip">{{ $log->ip_address ?? '-' }}</span></td>
                                <td class="audit-action-column">
                                    <a href="{{ route($detailRouteName, $log) }}" class="audit-detail-link">Detail</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8">
                                    <div class="audit-empty-state">
                                        <span><i class="fas fa-list-check" aria-hidden="true"></i></span>
                                        <strong>Belum ada log yang sesuai</strong>
                                        <p>Coba ubah rentang tanggal atau reset filter pencarian.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($logs->total() > 0)
                <div class="audit-table-footer">
                    <p>
                        Showing {{ number_format($logs->firstItem()) }} to {{ number_format($logs->lastItem()) }}
                        of {{ number_format($logs->total()) }} results
                    </p>

                    @if ($lastPage > 1)
                        <nav class="audit-pagination" aria-label="Pagination audit logs">
                            @if ($logs->onFirstPage())
                                <span class="is-disabled"><i class="fas fa-chevron-left" aria-hidden="true"></i></span>
                            @else
                                <a href="{{ $logs->previousPageUrl() }}" aria-label="Halaman sebelumnya">
                                    <i class="fas fa-chevron-left" aria-hidden="true"></i>
                                </a>
                            @endif

                            @php $previousPage = null; @endphp
                            @foreach ($paginationPages as $page)
                                @if ($previousPage !== null && $page - $previousPage > 1)
                                    <span class="audit-pagination-dots">...</span>
                                @endif

                                @if ($page === $currentPage)
                                    <span class="is-active" aria-current="page">{{ $page }}</span>
                                @else
                                    <a href="{{ $logs->url($page) }}">{{ $page }}</a>
                                @endif
                                @php $previousPage = $page; @endphp
                            @endforeach

                            @if ($logs->hasMorePages())
                                <a href="{{ $logs->nextPageUrl() }}" aria-label="Halaman berikutnya">
                                    <i class="fas fa-chevron-right" aria-hidden="true"></i>
                                </a>
                            @else
                                <span class="is-disabled"><i class="fas fa-chevron-right" aria-hidden="true"></i></span>
                            @endif
                        </nav>
                    @endif
                </div>
            @endif
        </div>
    </section>
</div>
