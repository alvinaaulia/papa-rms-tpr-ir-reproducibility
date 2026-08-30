@push('style')
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/audit/index.css') }}?v={{ filemtime(public_path('css/payroll/rules/audit/index.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/payroll/rules/audit/audit-select2.css') }}?v={{ filemtime(public_path('css/payroll/rules/audit/audit-select2.css')) }}">
@endpush

@push('scripts')
    <script src="{{ asset('library/bootstrap-daterangepicker/daterangepicker.js') }}"></script>
    <script src="{{ asset('js/payroll/rules/audit/index.js') }}?v={{ filemtime(public_path('js/payroll/rules/audit/index.js')) }}"></script>
@endpush

@push('pageScripts')
    <script src="{{ asset('js/payroll/rules/audit/audit-select2.js') }}?v={{ filemtime(public_path('js/payroll/rules/audit/audit-select2.js')) }}"></script>
@endpush
