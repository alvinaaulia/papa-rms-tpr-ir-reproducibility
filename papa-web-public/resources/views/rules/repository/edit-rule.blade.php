@extends('layouts.app-hrd')

@section('title', 'Edit Draft Aturan')

@php
    $components =
        $components ?? \App\Models\Rules\SalaryComponent::where('is_active', true)->orderBy('component_code')->get();

    $initialRule = [
        'id' => $ruleVersion->id,
        'version' => $ruleVersion->version,
        'name' => $ruleVersion->rule?->name ?? '',
        'description' => $ruleVersion->rule?->description ?? '',
        'definition' => is_array($ruleVersion->definition) ? $ruleVersion->definition : [],
        'status' => $ruleVersion->status,
        'approval_status' => $ruleVersion->approval_status,
    ];
    $isFromNewVersion = request()->boolean('from_new');
    $sourceVersionId = (int) request('source_version_id', 0);
@endphp

@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/repository/edit-rule.css') }}?v={{ filemtime(public_path('css/payroll/rules/repository/edit-rule.css')) }}">
@endpush

@section('main')
    <div class="main-content">
        <section class="section">
            <div class="section-header d-flex justify-content-between align-items-center flex-wrap" style="gap:12px;">
                <div>
                    <h1 class="mb-0">Edit Draft Aturan</h1>
                    <div class="text-muted">
                        Aturan {{ $initialRule['name'] ?: '-' }} • Versi {{ $initialRule['version'] }}
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center" style="gap:8px;">
                    <a href="{{ route('hrd.rules') }}" class="btn btn-light">
                        <i class="fas fa-arrow-left mr-1"></i> Kembali
                    </a>
                    @if ($isFromNewVersion)
                        <form method="POST" action="{{ route('hrd.rules.versions.cancel', $ruleVersion) }}"
                            onsubmit="return confirm('Batalkan pembuatan versi baru ini? Draft akan dihapus.');">
                            @csrf
                            <input type="hidden" name="from_new" value="1">
                            <input type="hidden" name="source_version_id" value="{{ $sourceVersionId }}">
                            <button type="submit" class="btn btn-light">
                                <i class="fas fa-times"></i> Cancel
                            </button>
                        </form>
                    @else
                        <a href="{{ route('hrd.rules.show', $ruleVersion) }}" class="btn btn-light">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    @endif
                    <button id="btnSaveDraft" class="btn btn-light">
                        <i class="fas fa-save"></i> Simpan Draft
                    </button>
                    <button id="btnSubmitDraft" class="btn btn-primary">
                        <i class="fas fa-paper-plane"></i> Simpan & Ajukan Approval
                    </button>
                </div>
            </div>

            <div class="editor-note mb-3">
                Draft ini masih bisa Anda ubah. Approval baru diajukan saat menekan tombol
                <b>Simpan & Ajukan Approval</b>.
            </div>

            <div class="rule-wrapper">
                @include('rules.repository.partials.left-panel', [
                    'isEditMode' => true,
                    'initialRule' => $initialRule,
                ])
                @include('rules.repository.partials.center-panel', [
                    'components' => $components,
                    'isEditMode' => true,
                    'initialRule' => $initialRule,
                ])
                @include('rules.repository.partials.right-panel')
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script type="application/json" id="payroll-edit-rule-config">
        {!! json_encode([
            'initialRule' => $initialRule,
            'showUrl' => route('hrd.rules.show', $ruleVersion),
            'updateUrl' => '/api/hrd/rules/versions/' . $ruleVersion->id,
            'simulateUrl' => '/api/hrd/rules/simulate',
            'availableRateKeys' => $availableRateKeys ?? [],
            'availableRateOptions' => $availableRateOptions ?? [],
            'conditionValueOptions' => $conditionValueOptions ?? [],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}
    </script>
    <script src="{{ asset('js/payroll/rules/repository/rule-guidance.js') }}?v={{ filemtime(public_path('js/payroll/rules/repository/rule-guidance.js')) }}"></script>
    <script src="{{ asset('js/payroll/rules/repository/rule-builder-core.js') }}?v={{ filemtime(public_path('js/payroll/rules/repository/rule-builder-core.js')) }}"></script>
    <script src="{{ asset('js/payroll/rules/repository/simulation-results.js') }}?v={{ filemtime(public_path('js/payroll/rules/repository/simulation-results.js')) }}"></script>
    <script src="{{ asset('js/payroll/rules/repository/edit-rule.js') }}?v={{ filemtime(public_path('js/payroll/rules/repository/edit-rule.js')) }}"></script>
@endpush
