<div class="rule-center-panel">

    {{-- TARGET COMPONENT --}}
    <div class="panel mb-3">
        <div class="block-head">
            <span class="tag">TARGET</span>
            <span class="title">Komponen Target</span>
            <span class="badge-wajib">Wajib</span>
        </div>

        <select id="actionCode" class="custom-select select2" data-minimum-results-for-search="Infinity"
            name="action_code">
            <option value="">-- pilih komponen --</option>
            @foreach ($components as $component)
                <option value="{{ $component->component_code }}"
                    data-component-name="{{ $component->component_name }}"
                    data-component-type="{{ $component->component_type }}">
                    {{ $component->component_code }} — {{ $component->component_name }}
                </option>
            @endforeach
        </select>
        @if (!empty($isEditMode))
            <div class="existing-value">
                <b>Data saat ini:</b>
                <span id="existingActionCode">{{ data_get($initialRule, 'definition.action.code', '-') }}</span>
            </div>
        @endif

        @if ($showRuleTemplate ?? true)
            <div class="builder-toolbar mt-3">
                <div class="builder-inline-control">
                    <label class="builder-inline-label" for="ruleTemplateSelect">Template Aturan</label>
                    <div class="builder-template-row">
                        <select id="ruleTemplateSelect" class="custom-select select2">
                            <option value="">-- pilih template --</option>
                        </select>
                        <button type="button" id="applyRuleTemplateBtn" class="btn-mini btn-template-apply">
                            Terapkan
                        </button>
                    </div>
                </div>
            </div>
        @endif

        <div id="targetContextGuidance" class="builder-inline-guidance mt-2">
            Pilih komponen target untuk melihat variabel yang direkomendasikan.
        </div>

        <div class="muted mt-2">
            Komponen yang akan dipengaruhi oleh aturan
        </div>
    </div>

    {{-- CONDITIONS --}}
    <div class="panel mb-3">
        <div class="block-head">
            <span class="tag">JIKA</span>
            <span class="title">Pembuat Kondisi</span>
            <span class="badge-wajib">Wajib</span>
        </div>

        <div class="builder-toolbar mb-3">
            <button type="button" id="addRootConditionBtn" class="btn-builder">
                <i class="fas fa-plus"></i> Tambah Kondisi
            </button>

            <button type="button" id="addRootGroupBtn" class="btn-builder btn-builder-secondary">
                <i class="fas fa-project-diagram"></i> Tambah Kelompok
            </button>
        </div>
        @if (!empty($isEditMode))
            <div class="existing-value mb-3">
                <b>Aturan saat ini:</b>
                <span id="existingConditionSummary">-</span>
            </div>
        @endif

        <div id="conditionsRoot" class="condition-root"></div>
        <div id="conditionSemanticHint" class="builder-inline-guidance mt-2">
            Gunakan pilihan kondisi yang selaras dengan komponen target agar aturan mudah diaudit.
        </div>

        <div class="muted mt-2">
            Susun aturan dengan kondisi tunggal atau kelompok DAN/ATAU bertingkat
        </div>
    </div>

    {{-- ACTION --}}
    <div class="panel mb-3">
        <div class="block-head">
            <span class="tag">MAKA</span>
            <span class="title">Aksi / Rumus</span>
            <span class="badge-wajib">Wajib</span>
        </div>

        <select id="actionType" class="custom-select mb-2 select2"
            data-minimum-results-for-search="Infinity" name="action_type">
            <option value="SET_COMPONENT">Tetapkan nilai komponen</option>
            <option value="ADD_COMPONENT">Tambahkan ke nilai komponen</option>
            {{-- <option value="MULTIPLY_COMPONENT">MULTIPLY COMPONENT</option>
            <option value="SUBTRACT_COMPONENT">SUBTRACT COMPONENT</option> --}}
        </select>
        @if (!empty($isEditMode))
            <div class="existing-value mb-2">
                <b>Data saat ini:</b>
                <span id="existingActionType">{{ data_get($initialRule, 'definition.action.type', '-') }}</span>
            </div>
        @endif

        <div class="builder-toolbar mt-3 mb-2">
            <div class="dropdown">
                <button type="button" class="btn-builder dropdown-toggle" id="addActionComponentBtn" data-toggle="dropdown"
                    aria-haspopup="true" aria-expanded="false">
                    <i class="fas fa-plus"></i> Tambah Komponen Aksi
                </button>
                <div class="dropdown-menu" aria-labelledby="addActionComponentBtn" id="addActionComponentMenu">
                    <button type="button" class="dropdown-item add-action-component-item" data-action-type="VARIABLE">
                        Variabel
                    </button>
                    <button type="button" class="dropdown-item add-action-component-item" data-action-type="OPERATOR">
                        Operasi
                    </button>
                    <button type="button" class="dropdown-item add-action-component-item" data-action-type="NUMBER">
                        Angka
                    </button>
                    <button type="button" class="dropdown-item add-action-component-item" data-action-type="OPEN_PAREN">
                        Kurung Buka
                    </button>
                    <button type="button" class="dropdown-item add-action-component-item" data-action-type="CLOSE_PAREN">
                        Kurung Tutup
                    </button>
                    <button type="button" class="dropdown-item add-action-component-item" data-action-type="RAW_TEXT">
                        Teks Manual
                    </button>
                </div>
            </div>
        </div>

        <div id="actionComponentsRoot" class="action-components-root"></div>

        <input id="actionValue" type="hidden" name="action_formula"
            value="{{ data_get($initialRule ?? [], 'definition.action.formula', '') }}" />
    </div>

    {{-- HIDDEN INPUTS --}}
    <input type="hidden" id="definitionJson" name="definition_json">
</div>

{{-- ===================== TEMPLATES ===================== --}}
<template id="conditionRowTemplate">
    <div class="condition-row builder-item">
        <div class="condition-grid">
            <select class="field custom-select select2">
                <option value="">-- pilih variabel --</option>
            </select>

            <select class="operator custom-select select2" data-minimum-results-for-search="Infinity">
                <option value="==">==</option>
                <option value="!=">!=</option>
                <option value=">">&gt;</option>
                <option value="<">&lt;</option>
                <option value=">=">&gt;=</option>
                <option value="<=">&lt;=</option>
                <option value="IN">termasuk dalam</option>
                <option value="NOT_IN">tidak termasuk dalam</option>
                <option value="CONTAINS">mengandung</option>
            </select>

            <input type="text" class="value form-control" placeholder='Contoh: Tetap atau 10'>
        </div>

        <div class="builder-actions-inline mt-2">
            <button type="button" class="btn-mini btn-danger-soft remove-condition">
                <i class="fas fa-trash"></i> Hapus
            </button>
        </div>
    </div>
</template>

<template id="conditionGroupTemplate">
    <div class="condition-group builder-item">
        <div class="group-header">
            <div class="group-header-left">
                <span class="group-badge">KELOMPOK</span>
                <select class="group-type custom-select select2" data-minimum-results-for-search="Infinity">
                    <option value="AND">DAN</option>
                    <option value="OR">ATAU</option>
                </select>
            </div>

            <div class="group-header-right">
                <button type="button" class="btn-mini add-condition-inside">
                    <i class="fas fa-plus"></i> Kondisi
                </button>

                <button type="button" class="btn-mini add-group-inside">
                    <i class="fas fa-project-diagram"></i> Kelompok
                </button>

                <button type="button" class="btn-mini btn-danger-soft remove-group">
                    <i class="fas fa-trash"></i> Hapus Kelompok
                </button>
            </div>
        </div>

        <div class="group-children"></div>
    </div>
</template>

<template id="actionComponentTemplate">
    <div class="action-component-row builder-item">
        <div class="action-component-grid">
            <div class="dropdown">
                <button type="button" class="btn-mini dropdown-toggle action-type-toggle" data-toggle="dropdown"
                    aria-haspopup="true" aria-expanded="false">
                    Tipe: -
                </button>
                <div class="dropdown-menu action-type-menu">
                    <button type="button" class="dropdown-item action-type-item" data-action-type="VARIABLE">Variabel</button>
                    <button type="button" class="dropdown-item action-type-item" data-action-type="OPERATOR">Operasi</button>
                    <button type="button" class="dropdown-item action-type-item" data-action-type="NUMBER">Angka</button>
                    <button type="button" class="dropdown-item action-type-item" data-action-type="OPEN_PAREN">Kurung Buka</button>
                    <button type="button" class="dropdown-item action-type-item" data-action-type="CLOSE_PAREN">Kurung Tutup</button>
                    <button type="button" class="dropdown-item action-type-item" data-action-type="RAW_TEXT">Teks Manual</button>
                </div>
            </div>

            <div class="action-piece-input-wrap">
                <div class="dropdown action-value-dropdown">
                    <button type="button" class="btn-mini dropdown-toggle action-value-toggle" data-toggle="dropdown"
                        aria-haspopup="true" aria-expanded="false">
                        Pilih Nilai
                    </button>
                    <div class="dropdown-menu action-value-menu"></div>
                </div>

                <input type="number" step="any" class="action-piece-number form-control d-none" placeholder="Isi angka">
                <input type="text" class="action-piece-raw form-control d-none" placeholder="Contoh: rates.custom_factor">
                <div class="action-piece-fixed d-none"></div>
            </div>
        </div>

        <div class="builder-actions-inline mt-2">
            <button type="button" class="btn-mini btn-danger-soft remove-action-component">
                <i class="fas fa-trash"></i> Hapus
            </button>
        </div>
    </div>
</template>

@once
    @push('style')
        <link rel="stylesheet"
            href="{{ asset('css/payroll/rules/repository/partials/center-panel.css') }}?v={{ filemtime(public_path('css/payroll/rules/repository/partials/center-panel.css')) }}">
    @endpush
@endonce

{{-- <script>
    document.addEventListener('DOMContentLoaded', function() {
        const conditionsRoot = document.getElementById('conditionsRoot');
        const jsonPreview = document.getElementById('jsonPreview');
        const definitionInput = document.getElementById('definitionJson');

        const ruleNameInput = document.getElementById('ruleName');
        const actionCodeInput = document.getElementById('actionCode');
        const actionTypeInput = document.getElementById('actionType');
        const actionValueInput = document.getElementById('actionValue');

        const addRootConditionBtn = document.getElementById('addRootConditionBtn');
        const addRootGroupBtn = document.getElementById('addRootGroupBtn');

        function createConditionRow() {
            const template = document.getElementById('conditionRowTemplate');
            return template.content.firstElementChild.cloneNode(true);
        }

        function createGroup() {
            const template = document.getElementById('conditionGroupTemplate');
            return template.content.firstElementChild.cloneNode(true);
        }

        function appendCondition(targetContainer) {
            const row = createConditionRow();
            targetContainer.appendChild(row);
            bindRowEvents(row);
            updatePreview();
        }

        function appendGroup(targetContainer) {
            const group = createGroup();
            targetContainer.appendChild(group);
            bindGroupEvents(group);
            updatePreview();
        }

        function bindRowEvents(row) {
            row.querySelector('.remove-condition').addEventListener('click', function() {
                row.remove();
                updatePreview();
            });

            row.querySelectorAll('select, input').forEach(el => {
                el.addEventListener('input', updatePreview);
                el.addEventListener('change', updatePreview);
            });
        }

        function bindGroupEvents(group) {
            const childrenContainer = group.querySelector('.group-children');

            group.querySelector('.add-condition-inside').addEventListener('click', function() {
                appendCondition(childrenContainer);
            });

            group.querySelector('.add-group-inside').addEventListener('click', function() {
                appendGroup(childrenContainer);
            });

            group.querySelector('.remove-group').addEventListener('click', function() {
                group.remove();
                updatePreview();
            });

            group.querySelector('.group-type').addEventListener('change', updatePreview);
        }

        function parseValue(rawValue, operator) {
            const trimmed = String(rawValue ?? '').trim();

            if (operator === 'IN' || operator === 'NOT_IN') {
                return trimmed
                    .split(',')
                    .map(item => item.trim())
                    .filter(item => item !== '');
            }

            if (trimmed === 'true') return true;
            if (trimmed === 'false') return false;
            if (trimmed === 'null') return null;

            if (trimmed !== '' && !isNaN(trimmed)) {
                return Number(trimmed);
            }

            return trimmed;
        }

        const OPERATOR_TEXT = {
            "==": "sama dengan",
            "!=": "tidak sama dengan",
            ">": "lebih besar dari",
            "<": "lebih kecil dari",
            ">=": "lebih besar atau sama dengan",
            "<=": "lebih kecil atau sama dengan",
            "IN": "termasuk dalam",
            "NOT_IN": "tidak termasuk dalam",
            "CONTAINS": "mengandung"
        };

        function conditionToSentence(cond) {
            const field = cond.field;
            const operator = OPERATOR_TEXT[cond.operator] ?? cond.operator;
            const value = Array.isArray(cond.value) ?
                cond.value.join(", ") :
                cond.value;

            return `${field} ${operator} ${value}`;
        }

        function rulesToSentence(group) {
            if (!group || !group.rules) return "";
            const connector = group.type === "OR" ? "atau" : "dan";
            const parts = group.rules.map(rule => {

                if (rule.rules) {
                    return "(" + rulesToSentence(rule) + ")";
                }

                return conditionToSentence(rule);
            });

            return parts.join(` ${connector} `);
        }

        function buildRuleSentence() {
            const payload = buildRulePayload();
            const cond = payload.definition.conditions;
            const action = payload.definition.action;
            const conditionSentence = rulesToSentence(cond);
            const actionSentence =
                `${action.type.replaceAll("_"," ").toLowerCase()} komponen ${action.code} dengan formula ${action.formula}`;

            return `Jika ${conditionSentence} maka ${actionSentence}`;
        }


        function serializeContainer(container, type = 'AND') {
            const children = Array.from(container.children);
            const rules = [];

            children.forEach(child => {
                if (child.classList.contains('condition-row')) {
                    const field = child.querySelector('.field').value;
                    const operator = child.querySelector('.operator').value;
                    const valueRaw = child.querySelector('.value').value;

                    rules.push({
                        field: field,
                        operator: operator,
                        value: parseValue(valueRaw, operator)
                    });
                }

                if (child.classList.contains('condition-group')) {
                    const groupType = child.querySelector('.group-type').value;
                    const groupChildren = child.querySelector('.group-children');

                    rules.push({
                        type: groupType,
                        rules: serializeContainer(groupChildren, groupType).rules
                    });
                }
            });

            return {
                type: type,
                rules: rules
            };
        }

        function buildRulePayload() {
            return {
                name: ruleNameInput.value.trim(),
                definition: {
                    conditions: serializeContainer(conditionsRoot, 'AND'),
                    action: {
                        type: actionTypeInput.value,
                        code: actionCodeInput.value,
                        formula: actionValueInput.value.trim()
                    }
                }
            };
        }

        function updatePreview() {
            const payload = buildRulePayload();
            const ruleSentence = buildRuleSentence();
            document.getElementById("ruleSentencePreview").innerText = ruleSentence;
            definitionInput.value = JSON.stringify(payload.definition);
        }

        addRootConditionBtn.addEventListener('click', function() {
            appendCondition(conditionsRoot);
        });

        addRootGroupBtn.addEventListener('click', function() {
            appendGroup(conditionsRoot);
        });

        [ruleNameInput, actionCodeInput, actionTypeInput, actionValueInput].forEach(el => {
            el.addEventListener('input', updatePreview);
            el.addEventListener('change', updatePreview);
        });

        appendCondition(conditionsRoot);
        updatePreview();
    });
</script> --}}
