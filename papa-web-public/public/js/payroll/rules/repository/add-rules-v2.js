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

const addRuleConfig = readJsonConfig('payroll-add-rule-config');

function bootAddRuleBuilder() {
    if (typeof window.createPayrollRuleBuilder !== 'function') {
        console.error('createPayrollRuleBuilder belum tersedia.');
        return;
    }

    const builder = window.createPayrollRuleBuilder({
        mode: 'create',
        api: {
            storeUrl: addRuleConfig.storeUrl || '/api/hrd/rules',
            simulateUrl: addRuleConfig.simulateUrl || '/api/hrd/rules/simulate',
        },
        redirect: {
            rulesIndexUrl: addRuleConfig.rulesIndexUrl || '/hrd/rules',
        },
    });

    builder.init();
}

if (document.readyState === 'complete') {
    bootAddRuleBuilder();
} else {
    window.addEventListener('load', bootAddRuleBuilder, { once: true });
}
