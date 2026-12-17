// File ini dibuat otomatis oleh Pembuat Skenario. Jangan diedit manual.
import { test, expect } from '@playwright/test';
import { login, waitForLoading, fillSelect2 } from '../utils/helpers';

const baseUrl = process.env.BASE_URL || '';

test('Mencari data purchasing @purchasing @smoke', async ({ page }) => {
    await login(page);
    await page.goto(baseUrl + '/purchasing/order');
    await page.locator('#btnSearch').click();
    await page.locator('#dtNoBPB').fill('BPB-26-12-00004');
});