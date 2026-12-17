<?php

return [
    'login' => [
        'label'    => 'Login',
        'fields'   => [],
        'template' => "await login(page);",
    ],

    'goto' => [
        'label'    => 'Buka halaman',
        'fields'   => ['url' => 'Alamat (contoh /purchasing/order)'],
        'template' => "await page.goto(baseUrl + {url});",
    ],

    'waitLoading' => [
        'label'    => 'Tunggu loading',
        'fields'   => [],
        'template' => "await waitForLoading(page);",
    ],

    'clickButton' => [
        'label'    => 'Klik tombol',
        'fields'   => ['text' => 'Teks tombol'],
        'template' => "await page.getByRole('button', { name: {text} }).click();",
    ],

    'clickText' => [
        'label'    => 'Klik teks/link',
        'fields'   => ['text' => 'Teks'],
        'template' => "await page.getByText({text}).first().click();",
    ],

    'fill' => [
        'label'    => 'Isi kolom',
        'fields'   => ['id' => 'ID kolom', 'value' => 'Isi'],
        'template' => "await page.locator({id}).fill({value});",
    ],

    'select' => [
        'label'    => 'Pilih dropdown',
        'fields'   => ['label'  => 'Label kolom', 'option' => 'Pilihan'],
        'template' => "await page.getByLabel({label}).selectOption({ label: {option} });",
    ],

    'check' => [
        'label'    => 'Centang checkbox',
        'fields'   => ['label' => 'Label'],
        'template' => "await page.getByLabel({label}).check();",
    ],

    'seeText' => [
        'label'    => 'Pastikan teks muncul',
        'fields'   => ['text' => 'Teks'],
        'template' => "await expect(page.getByText({text}).first()).toBeVisible();",
    ],

    'wait' => [
        'label'    => 'Jeda',
        'fields'   => ['seconds' => 'Detik'],
        'template' => "await page.waitForTimeout({seconds});",
    ],

    'select2' => [
        'label'    => 'Pilih Select2',
        'fields'   => ['selector' => 'Selector (contoh #supplier)', 'search' => 'Teks yang dicari'],
        'template' => "await fillSelect2(page, {selector}, {search});",
    ],

    'pickFromModal' => [
        'label'    => 'Pilih dari modal tabel',
        'fields'   => ['modal' => 'Nama modal (judul)', 'row' => 'Baris ke- (mulai dari 1)'],
        'template' => "await page.locator('.modal:visible', { hasText: {modal} }).locator('tbody tr').nth({row}).locator('button, a.btn, input[type=button]').first().click();",
    ],

    'closeSuccessPopup' => [
        'label'    => 'Tutup popup sukses',
        'fields'   => [],
        'template' => "await page.locator('.swal2-popup:visible, .swal-modal:visible, .sweet-alert:visible').getByRole('button', { name: 'OK' }).click();",
    ],

    'saveVariable' => [
        'label'    => 'Simpan nilai ke variabel',
        'fields'   => ['variable' => 'Nama variabel (contoh noPo)', 'label' => 'Label kolom'],
        'template' => "const {variable} = await page.getByLabel({label}).inputValue();",
    ],
];
