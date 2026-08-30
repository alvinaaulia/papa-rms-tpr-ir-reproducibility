function readJsonConfig(elementId) {
    const element = document.getElementById(elementId);
    if (!element) {
        return {};
    }

    try {
        return JSON.parse(element.textContent || '{}');
    } catch (error) {
        console.error('Invalid JSON config:', elementId, error);
        return {};
    }
}

const editRuleConfig = readJsonConfig('payroll-edit-rule-config');

document.addEventListener('DOMContentLoaded', function () {
    if (typeof window.createPayrollRuleBuilder !== 'function') {
        console.error('createPayrollRuleBuilder belum tersedia.');
        return;
    }

    const initialRule = editRuleConfig.initialRule || {};
    const builder = window.createPayrollRuleBuilder({
        mode: 'edit',
        initialRule,
        api: {
            updateUrl: editRuleConfig.updateUrl || `/api/hrd/rules/versions/${initialRule.id}`,
            simulateUrl: editRuleConfig.simulateUrl || '/api/hrd/rules/simulate',
        },
        redirect: {
            showUrl: editRuleConfig.showUrl || '/hrd/rules',
        },
    });

    builder.init();

    if (window.PayrollRuleSimulationResults?.init) {
        window.PayrollRuleSimulationResults.init({
            factsElementId: 'wizardFactsPreview',
        });
    }
});
