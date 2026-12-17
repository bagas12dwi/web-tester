// File ini dibuat otomatis oleh Pembuat Skenario. Jangan diedit manual.
import { test, expect } from '@playwright/test';
import { login, waitForLoading, fillSelect2 } from '../utils/helpers';

const baseUrl = process.env.BASE_URL || '';

test('Dapat memuat halaman daftar pesanan pembelian dengan benar @purchasing @smoke', async ({ page }) => {
    await login(page);
    await page.goto(baseUrl + '/purchasing/order');
    await expect(page.getByText('Pembelian').first()).toBeVisible();
    await expect(page.getByText('PO-26').first()).toBeVisible();
    await page.goto(baseUrl + '/purchasing/order/create');
    await page.locator('#note').fill('E2E-' + Date.now());
});
