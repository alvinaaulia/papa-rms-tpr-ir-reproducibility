@php
    $selectId = $selectId ?? 'filterEmployee';
    $selectName = $selectName ?? null;
    $label = $label ?? 'Karyawan';
    $showLabel = $showLabel ?? true;
    $wrapperClass = $wrapperClass ?? '';
    $allOptionLabel = $allOptionLabel ?? 'Semua Karyawan';
    $employeesUrl = $employeesUrl ?? null;
@endphp

<div class="presence-recap-form-group presence-employee-filter {{ $wrapperClass }}">
    @if ($showLabel)
        <label class="presence-recap-label" for="{{ $selectId }}">
            <i class="fas fa-user"></i> {{ $label }}
        </label>
    @endif
    <select class="presence-recap-select presence-employee-select"
        id="{{ $selectId }}"
        @if ($selectName) name="{{ $selectName }}" @endif
        @if ($employeesUrl) data-employees-url="{{ $employeesUrl }}" @endif
        @if (!empty($multiple)) multiple @endif
        aria-label="{{ $label }}">
        <option value="">{{ $allOptionLabel }}</option>
    </select>
</div>
