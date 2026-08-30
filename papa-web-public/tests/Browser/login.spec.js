import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

test('login page is usable at the supported desktop viewport and has no serious accessibility violations', async ({ page }) => {
    await page.goto('/login');

    await expect(page).toHaveTitle(/Login.*PAPA/i);
    await expect(page.getByRole('heading', { name: /Selamat datang di PAPA/i })).toBeVisible();
    await expect(page.getByLabel('Email')).toBeVisible();
    await expect(page.getByLabel('Password', { exact: true })).toHaveAttribute('type', 'password');
    await expect(page.getByLabel('Ingat Saya')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Login' })).toBeVisible();

    await page.getByRole('button', { name: 'Tampilkan password' }).click();
    await expect(page.getByLabel('Password', { exact: true })).toHaveAttribute('type', 'text');
    await expect(page.getByRole('button', { name: 'Sembunyikan password' })).toBeVisible();

    const layout = await page.evaluate(() => {
        const rectangle = (selector) => {
            const element = document.querySelector(selector);
            const bounds = element?.getBoundingClientRect();

            return bounds
                ? { width: bounds.width, height: bounds.height }
                : null;
        };

        return {
            viewport: { width: window.innerWidth, height: window.innerHeight },
            leftPanel: rectangle('.login-left'),
            rightPanel: rectangle('.login-right'),
            form: rectangle('.login-form'),
            email: rectangle('input[type="email"]'),
        };
    });

    expect(layout.viewport).toEqual({ width: 1280, height: 720 });
    expect(layout.leftPanel).not.toBeNull();
    expect(layout.rightPanel).not.toBeNull();
    expect(layout.form).not.toBeNull();
    expect(layout.email).not.toBeNull();
    expect(layout.leftPanel.width).toBeGreaterThanOrEqual(360);
    expect(layout.rightPanel.width).toBeGreaterThanOrEqual(800);
    expect(layout.form.width).toBeGreaterThanOrEqual(280);
    expect(layout.email.width).toBeGreaterThanOrEqual(260);

    const hasHorizontalOverflow = await page.evaluate(
        () => document.documentElement.scrollWidth > window.innerWidth + 1,
    );
    expect(hasHorizontalOverflow).toBe(false);

    const accessibility = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa'])
        .analyze();
    const blockingViolations = accessibility.violations.filter(
        ({ impact }) => impact === 'critical' || impact === 'serious',
    );
    expect(blockingViolations).toEqual([]);
});
