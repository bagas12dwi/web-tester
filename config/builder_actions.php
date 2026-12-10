<?php

/*
|--------------------------------------------------------------------------
| Daftar aksi Pembuat Skenario
|--------------------------------------------------------------------------
| Kunci array  = nilai "action" di JSON steps.
| label        = teks di dropdown.
| fields       = kolom isian: kunci => label kolom di form.
| template     = baris Playwright. {kunci} diganti isian user (sudah aman).
| types        = (opsional) tipe kolom. Default string.
|                'ms' = angka detik, diubah jadi milidetik.
|
| Tambah aksi baru = tambah satu blok di sini. Tanpa ubah kode lain.
*/

return [

    'login' => [
        'label' => 'Login',
        'fields' => [],
        'template' => 'await login(page);',
    ],

    'goto' => [
        'label' => 'Buka halaman',
        'fields' => ['url' => 'Alamat (contoh /purchasing/order)'],
        'template' => 'await page.goto(baseUrl + {url});',
    ],

    'waitLoading' => [
        'label' => 'Tunggu loading',
        'fields' => [],
        'template' => 'await waitForLoading(page);',
    ],

    'clickButton' => [
        'label' => 'Klik tombol',
        'fields' => ['text' => 'Teks tombol'],
        'template' => "await page.getByRole('button', { name: {text} }).click();",
    ],

    'clickText' => [
        'label' => 'Klik teks/link',
        'fields' => ['text' => 'Teks'],
        'template' => 'await page.getByText({text}).first().click();',
    ],

    'fill' => [
        'label' => 'Isi kolom',
        'fields' => ['label' => 'Label kolom', 'value' => 'Isi'],
        'template' => 'await page.getByLabel({label}).fill({value});',
    ],

    'select' => [
        'label' => 'Pilih dropdown',
        'fields' => ['label' => 'Label kolom', 'option' => 'Pilihan'],
        'template' => 'await page.getByLabel({label}).selectOption({ label: {option} });',
    ],

    'check' => [
        'label' => 'Centang checkbox',
        'fields' => ['label' => 'Label'],
        'template' => 'await page.getByLabel({label}).check();',
    ],

    'seeText' => [
        'label' => 'Pastikan teks muncul',
        'fields' => ['text' => 'Teks'],
        'template' => 'await expect(page.getByText({text}).first()).toBeVisible();',
    ],

    'wait' => [
        'label' => 'Jeda',
        'fields' => ['seconds' => 'Detik'],
        'types' => ['seconds' => 'ms'],
        'template' => 'await page.waitForTimeout({seconds});',
    ],

];