import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test } from '@playwright/test';

const testDirectory = path.dirname(fileURLToPath(import.meta.url));
const projectRoot = path.resolve(testDirectory, '..', '..');

async function loadScript(page, relativePath) {
    const source = fs.readFileSync(path.join(projectRoot, relativePath), 'utf8');
    await page.addScriptTag({ content: source });
}

test('RMS client keeps decimal rupiah visible and accepts configured flat-rate formulas', async ({ page }) => {
    await page.goto('/login');
    await page.evaluate(() => {
        const config = document.createElement('script');
        config.id = 'payroll-add-rule-config';
        config.type = 'application/json';
        config.textContent = JSON.stringify({
            availableRateOptions: [
                {
                    rateKey: 'audit_bonus_amount',
                    label: 'Tarif Bonus Audit',
                    unit: 'IDR',
                    rateType: 'EARNING',
                    source: 'catalog',
                },
            ],
        });
        document.body.appendChild(config);
    });

    await loadScript(page, 'public/js/payroll/rules/repository/rule-guidance.js');
    await loadScript(page, 'public/js/payroll/rules/repository/simulation-results.js');

    const result = await page.evaluate(() => {
        const target = window.PayrollRuleGuidance.TARGET_PROFILE_REGISTRY.ALLOWANCE;
        const semantic = window.PayrollRuleGuidance.evaluateSemantic({
            definition: {
                conditions: {
                    condition: 'AND',
                    rules: [{ field: 'employee.basic_salary', operator: '>=', value: 0 }],
                },
                action: {
                    type: 'ADD_COMPONENT',
                    code: 'AUDIT_BONUS',
                    formula: 'rates.audit_bonus_amount',
                },
            },
        }, { targetContext: target, mode: 'BASIC' });

        return {
            formattedEarning: window.PayrollRuleSimulationResults.formatMoney('123456.78'),
            formattedDeduction: window.PayrollRuleSimulationResults.formatMoney('23456.79'),
            semantic,
        };
    });

    expect(result.formattedEarning).toMatch(/123\.456,78/);
    expect(result.formattedDeduction).toMatch(/23\.456,79/);
    expect(result.semantic.warnings).toEqual([]);
    expect(result.semantic.confidence.label).toBe('Umum digunakan');
    expect(result.semantic.confidence.score).toBeGreaterThanOrEqual(75);
});

test('RMS feedback replaces blocking browser alerts on RMS pages', async ({ page }) => {
    await page.goto('/login');
    await page.evaluate(() => window.history.replaceState({}, '', '/hrd/rules'));

    let nativeDialogOpened = false;
    page.on('dialog', async (dialog) => {
        nativeDialogOpened = true;
        await dialog.dismiss();
    });

    await loadScript(page, 'public/js/payroll/rms-feedback.js');
    await page.evaluate(() => window.alert('Aturan berhasil disimpan.'));

    await expect(page.locator('.rms-feedback__message')).toHaveText('Aturan berhasil disimpan.');
    await expect(page.locator('.rms-feedback--success')).toBeVisible();
    expect(nativeDialogOpened).toBe(false);
});
