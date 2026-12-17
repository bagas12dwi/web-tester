// File ini dibuat otomatis oleh Pembuat Skenario. Jangan diedit manual.
import { test, expect } from '@playwright/test';
import { login, waitForLoading, fillSelect2 } from '../utils/helpers';

const baseUrl = process.env.BASE_URL || '';

test('Menampilkan entri pembelian lebih dari 10 @purchasing', async ({ page }) => {
    await login(page);
    await page.goto(baseUrl + '/purchasing/order');
    await page.getByLabel('Show').selectOption({ label: 'All' });
});