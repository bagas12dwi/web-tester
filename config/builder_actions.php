<?php

/*
|--------------------------------------------------------------------------
| Daftar aksi Pembuat Skenario
|--------------------------------------------------------------------------
| Kunci array  = nilai "action" di JSON steps.
| group        = judul kelompok di dropdown ("Dasar" atau "ERP").
| label        = teks di dropdown.
| fields       = kolom isian: kunci => label kolom di form.
| placeholders = (opsional) contoh isian per kolom, tampil di form.
| template     = kode Playwright. {kunci} diganti isian user (sudah aman).
|                Boleh lebih dari satu baris.
| types        = (opsional) tipe kolom. Default string.
|     ms         angka detik -> milidetik
|     index      nomor baris mulai 1 -> indeks mulai 0
|     identifier nama variabel JS (huruf/angka/_), tidak boleh kembar/dicadangkan
|     token      huruf/angka/_/- saja (contoh: nama modal)
|
| Tambah aksi baru = tambah satu blok di sini. Tanpa ubah kode lain.
*/

return [

    // ---------------------------------------------------------------- Dasar

    'login' => [
        'group' => 'Dasar',
        'label' => 'Login',
        'fields' => [],
        'template' => 'await login(page);',
    ],

    'goto' => [
        'group' => 'Dasar',
        'label' => 'Buka halaman',
        'fields' => ['url' => 'Alamat'],
        'placeholders' => ['url' => '/purchasing/order'],
        'template' => 'await page.goto(baseUrl + {url});',
    ],

    'waitLoading' => [
        'group' => 'Dasar',
        'label' => 'Tunggu loading',
        'fields' => [],
        'template' => 'await waitForLoading(page);',
    ],

    'clickButton' => [
        'group' => 'Dasar',
        'label' => 'Klik tombol',
        'fields' => ['text' => 'Teks tombol'],
        'placeholders' => ['text' => 'Simpan'],
        'template' => "await page.getByRole('button', { name: {text} }).click();",
    ],

    'clickText' => [
        'group' => 'Dasar',
        'label' => 'Klik teks/link',
        'fields' => ['text' => 'Teks'],
        'placeholders' => ['text' => 'Pembelian'],
        'template' => 'await page.getByText({text}).first().click();',
    ],

    'fill' => [
        'group' => 'Dasar',
        'label' => 'Isi kolom',
        'fields' => ['label' => 'Label kolom', 'value' => 'Isi'],
        'placeholders' => ['label' => 'Keterangan', 'value' => 'E2E-{waktu}'],
        'template' => 'await page.getByLabel({label}).fill({value});',
    ],

    'select' => [
        'group' => 'Dasar',
        'label' => 'Pilih dropdown',
        'fields' => ['label' => 'Label kolom', 'option' => 'Pilihan'],
        'placeholders' => ['label' => 'Gudang', 'option' => 'Pusat'],
        'template' => 'await page.getByLabel({label}).selectOption({ label: {option} });',
    ],

    'check' => [
        'group' => 'Dasar',
        'label' => 'Centang checkbox',
        'fields' => ['label' => 'Label'],
        'placeholders' => ['label' => 'Aktif'],
        'template' => 'await page.getByLabel({label}).check();',
    ],

    'seeText' => [
        'group' => 'Dasar',
        'label' => 'Pastikan teks muncul',
        'fields' => ['text' => 'Teks'],
        'placeholders' => ['text' => 'Berhasil'],
        'template' => 'await expect(page.getByText({text}).first()).toBeVisible();',
    ],

    'wait' => [
        'group' => 'Dasar',
        'label' => 'Jeda',
        'fields' => ['seconds' => 'Detik'],
        'placeholders' => ['seconds' => '2'],
        'types' => ['seconds' => 'ms'],
        'template' => 'await page.waitForTimeout({seconds});',
    ],

    // ------------------------------------------------------------------ ERP

    'select2' => [
        'group' => 'ERP',
        'label' => 'Pilih Select2',
        'fields' => ['selector' => 'Selector', 'text' => 'Teks yang dicari'],
        'placeholders' => ['selector' => '#supplier', 'text' => 'CIEN'],
        'template' => 'await fillSelect2(page, {selector}, {text});',
    ],

    // Modal ERP: tabel #<modal>_datatable, tombol pilih .btn_aksi_submit.
    // Setelah memilih, modal ditutup lewat jQuery (pola yang sama dengan spec developer).
    'modalPick' => [
        'group' => 'ERP',
        'label' => 'Pilih dari modal tabel',
        'fields' => ['modal' => 'Nama modal', 'row' => 'Baris ke-'],
        'placeholders' => ['modal' => 'modal_supplier', 'row' => '1'],
        'types' => ['modal' => 'token', 'row' => 'index'],
        'template' => <<<'TS'
await page.locator('#' + {modal} + '_datatable tbody tr .btn_aksi_submit').nth({row}).click();
await page.waitForTimeout(800);
await page.evaluate((id) => { const $ = (window as any).$; if ($) { $('#' + id).modal('hide'); $('.modal-backdrop').remove(); $('body').removeClass('modal-open'); } }, {modal});
TS,
    ],

    'closeSwal' => [
        'group' => 'ERP',
        'label' => 'Tutup popup sukses',
        'fields' => [],
        'template' => "await page.locator('.swal2-confirm').first().click();",
    ],

    'saveVar' => [
        'group' => 'ERP',
        'label' => 'Simpan nilai ke variabel',
        'fields' => ['variable' => 'Nama variabel', 'label' => 'Label kolom'],
        'placeholders' => ['variable' => 'noPo', 'label' => 'No PO'],
        'types' => ['variable' => 'identifier'],
        'template' => 'const {variable} = await page.getByLabel({label}).inputValue();',
    ],

];