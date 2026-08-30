@php
    use App\Support\AuditTrailPresenter;

    $timestamp = $log->action_date ?? $log->created_at;
@endphp

<div class="main-content audit-detail-page">
    <section class="section">
        <div class="section-header audit-detail-heading">
            <div>
                <h1>Detail Audit Trail</h1>
                <p>Bandingkan kondisi sebelum dan sesudah aktivitas dilakukan.</p>
            </div>

            <a href="{{ route($backRouteName) }}" class="audit-detail-back">
                <i class="fas fa-arrow-left" aria-hidden="true"></i>
                <span>Kembali</span>
            </a>
        </div>

        <div class="detail-card">
            <div class="detail-header">
                <div class="detail-header-content">
                    <div>
                        <div class="detail-title">
                            {{ AuditTrailPresenter::actionLabel($log->action_type) }}
                        </div>
                        <div class="detail-meta">
                            Oleh {{ $log->user?->name ?? 'System / Unknown User' }}<br>
                            @if ($log->ruleVersion?->rule?->name)
                                Rule: {{ $log->ruleVersion->rule->name }}
                                @if ($log->ruleVersion?->version)
                                    &middot; Versi {{ $log->ruleVersion->version }}
                                @endif
                                <br>
                            @endif
                            Waktu: {{ $timestamp?->format('d M Y H:i:s') ?? '-' }}<br>
                            IP: {{ $log->ip_address ?? '-' }}
                        </div>
                    </div>

                    <span class="audit-badge {{ AuditTrailPresenter::badgeClass($log->action_type) }}">
                        {{ $log->action_type }}
                    </span>
                </div>
            </div>

            <div class="detail-body">
                <div class="note-box">
                    {{ $log->notes ?: 'Tidak ada catatan tambahan pada aktivitas ini.' }}
                </div>

                <div class="compare-grid">
                    <div class="json-box">
                        <div class="json-title">Sebelum</div>
                        <pre>{{ $log->before_json ? json_encode($log->before_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : 'Tidak ada data sebelum perubahan.' }}</pre>
                    </div>

                    <div class="json-box">
                        <div class="json-title">Sesudah</div>
                        <pre>{{ $log->after_json ? json_encode($log->after_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : 'Tidak ada data sesudah perubahan.' }}</pre>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>
