// File ini dibuat otomatis oleh Pembuat Skenario. Jangan diedit manual.
import { test, expect } from '@playwright/test';
import { login, waitForLoading, fillSelect2 } from '../utils/helpers';

const baseUrl = process.env.BASE_URL || '';

test('Testing @purchasing @smoke', async ({ page }) => {
    await login(page);
    await page.goto(baseUrl + '/purchasing/order/create');
    await fillSelect2(page, '#person_name', 'CIEN MING');
});