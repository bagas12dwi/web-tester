<?php

namespace Tests\Unit;

use App\Models\TestBuilder;
use App\Services\SpecGenerator;
use InvalidArgumentException;
use Tests\TestCase;

class SpecGeneratorTest extends TestCase
{
    /** Buat model TestBuilder di memori (tanpa DB), lalu hasilkan kode. */
    private function generate(array $steps, string $name = 'Contoh', ?string $tags = null): string
    {
        $b = new TestBuilder(['name' => $name, 'tags' => $tags, 'steps' => $steps]);

        return (new SpecGenerator())->generate($b);
    }

    /** Ambil baris langkah pertama saja (tanpa header/footer). */
    private function line(array $step): string
    {
        $lines = explode("\n", $this->generate([$step]));

        return trim($lines[5]); // 5 baris header, langkah ada di baris ke-6
    }

    /** Semua baris isi test (tanpa header, footer, dan indentasi) dari beberapa langkah. */
    private function body(array $steps): string
    {
        $lines = explode("\n", rtrim($this->generate($steps)));
        $inner = array_slice($lines, 5, -1); // buang 5 baris header dan baris penutup });

        return implode("\n", array_map(fn ($l) => preg_replace('/^  /', '', $l), $inner));
    }

    public function test_contoh_bagian_5_menghasilkan_file_bagian_6(): void
    {
        $steps = [
            ['action' => 'login'],
            ['action' => 'goto', 'url' => '/purchasing/order/create'],
            ['action' => 'waitLoading'],
            ['action' => 'fill', 'label' => 'Keterangan', 'value' => 'E2E-{waktu}'],
            ['action' => 'clickButton', 'text' => 'Simpan'],
            ['action' => 'seeText', 'text' => 'Berhasil'],
        ];

        $expected = <<<'TS'
// File ini dibuat otomatis oleh Pembuat Skenario. Jangan diedit manual.
import { test, expect } from '@playwright/test';
import { login, waitForLoading, fillSelect2 } from '../utils/helpers';
const baseUrl = process.env.BASE_URL || '';
test('Buat Order Pembelian @purchasing', async ({ page }) => {
  await login(page);
  await page.goto(baseUrl + '/purchasing/order/create');
  await waitForLoading(page);
  await page.getByLabel('Keterangan').fill('E2E-' + Date.now());
  await page.getByRole('button', { name: 'Simpan' }).click();
  await expect(page.getByText('Berhasil').first()).toBeVisible();
});

TS;

        $this->assertSame($expected, $this->generate($steps, 'Buat Order Pembelian', '@purchasing'));
    }

    // ---- Satu test per aksi (10 aksi tahap 1) ----

    public function test_aksi_login(): void
    {
        $this->assertSame('await login(page);', $this->line(['action' => 'login']));
    }

    public function test_aksi_goto(): void
    {
        $this->assertSame(
            "await page.goto(baseUrl + '/purchasing/order');",
            $this->line(['action' => 'goto', 'url' => '/purchasing/order'])
        );
    }

    public function test_aksi_wait_loading(): void
    {
        $this->assertSame('await waitForLoading(page);', $this->line(['action' => 'waitLoading']));
    }

    public function test_aksi_click_button(): void
    {
        $this->assertSame(
            "await page.getByRole('button', { name: 'Simpan' }).click();",
            $this->line(['action' => 'clickButton', 'text' => 'Simpan'])
        );
    }

    public function test_aksi_click_text(): void
    {
        $this->assertSame(
            "await page.getByText('Pembelian').first().click();",
            $this->line(['action' => 'clickText', 'text' => 'Pembelian'])
        );
    }

    public function test_aksi_fill(): void
    {
        $this->assertSame(
            "await page.getByLabel('Keterangan').fill('E2E123');",
            $this->line(['action' => 'fill', 'label' => 'Keterangan', 'value' => 'E2E123'])
        );
    }

    public function test_aksi_select(): void
    {
        $this->assertSame(
            "await page.getByLabel('Gudang').selectOption({ label: 'Pusat' });",
            $this->line(['action' => 'select', 'label' => 'Gudang', 'option' => 'Pusat'])
        );
    }

    public function test_aksi_check(): void
    {
        $this->assertSame(
            "await page.getByLabel('Aktif').check();",
            $this->line(['action' => 'check', 'label' => 'Aktif'])
        );
    }

    public function test_aksi_see_text(): void
    {
        $this->assertSame(
            "await expect(page.getByText('Berhasil').first()).toBeVisible();",
            $this->line(['action' => 'seeText', 'text' => 'Berhasil'])
        );
    }

    public function test_aksi_wait(): void
    {
        $this->assertSame(
            'await page.waitForTimeout(2000);',
            $this->line(['action' => 'wait', 'seconds' => '2'])
        );
    }

    // ---- Keamanan: isian berisi tanda kutip ----

    public function test_isian_dengan_tanda_kutip_ganda_tidak_merusak_kode(): void
    {
        $this->assertSame(
            "await page.getByLabel('Toko').fill('Toko \"Maju\"');",
            $this->line(['action' => 'fill', 'label' => 'Toko', 'value' => 'Toko "Maju"'])
        );
    }

    public function test_isian_dengan_tanda_kutip_tunggal_di_escape(): void
    {
        $this->assertSame(
            "await page.getByLabel('Toko').fill('Toko \\'Maju\\'');",
            $this->line(['action' => 'fill', 'label' => 'Toko', 'value' => "Toko 'Maju'"])
        );
    }

    public function test_isian_dengan_backslash_dan_baris_baru_di_escape(): void
    {
        $this->assertSame(
            "await page.getByLabel('A').fill('x\\\\y\\nz');",
            $this->line(['action' => 'fill', 'label' => 'A', 'value' => "x\\y\nz"])
        );
    }

    // ---- Penanda {waktu} ----

    public function test_waktu_di_tengah_teks(): void
    {
        $this->assertSame(
            "await page.getByLabel('A').fill('E2E-' + Date.now() + '-x');",
            $this->line(['action' => 'fill', 'label' => 'A', 'value' => 'E2E-{waktu}-x'])
        );
    }

    public function test_waktu_saja_menjadi_string(): void
    {
        $this->assertSame(
            "await page.getByLabel('A').fill(String(Date.now()));",
            $this->line(['action' => 'fill', 'label' => 'A', 'value' => '{waktu}'])
        );
    }

    // ---- Error ----

    public function test_aksi_tidak_dikenal_melempar_error(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->generate([['action' => 'hapusSemua']]);
    }

    public function test_detik_bukan_angka_melempar_error(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->generate([['action' => 'wait', 'seconds' => 'abc']]);
    }

    // ---- Aksi ERP (tahap 2) ----

    public function test_aksi_select2(): void
    {
        $this->assertSame(
            "await fillSelect2(page, '#supplier', 'CIEN');",
            $this->line(['action' => 'select2', 'selector' => '#supplier', 'text' => 'CIEN'])
        );
    }

    public function test_select2_selector_berkutip_tidak_merusak_kode(): void
    {
        $this->assertSame(
            "await fillSelect2(page, 'input[name=\"supplier\"]', 'CIEN');",
            $this->line(['action' => 'select2', 'selector' => 'input[name="supplier"]', 'text' => 'CIEN'])
        );
    }

    public function test_aksi_modal_pick_baris_1_menjadi_nth_0(): void
    {
        $expected = <<<'TS'
await page.locator('#' + 'modal_supplier' + '_datatable tbody tr .btn_aksi_submit').nth(0).click();
await page.waitForTimeout(800);
await page.evaluate((id) => { const $ = (window as any).$; if ($) { $('#' + id).modal('hide'); $('.modal-backdrop').remove(); $('body').removeClass('modal-open'); } }, 'modal_supplier');
TS;

        $this->assertSame(
            $expected,
            $this->body([['action' => 'modalPick', 'modal' => 'modal_supplier', 'row' => '1']])
        );
    }

    public function test_modal_pick_baris_3_menjadi_nth_2(): void
    {
        $out = $this->body([['action' => 'modalPick', 'modal' => 'modal_customer', 'row' => '3']]);

        $this->assertStringContainsString(".nth(2).click();", $out);
    }

    public function test_modal_pick_semua_baris_ikut_diindentasi(): void
    {
        $file = $this->generate([['action' => 'modalPick', 'modal' => 'modal_supplier', 'row' => '1']]);

        foreach (array_slice(explode("\n", rtrim($file)), 5, 3) as $line) {
            $this->assertStringStartsWith('  await ', $line);
        }
    }

    public function test_modal_pick_nama_modal_berbahaya_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->generate([['action' => 'modalPick', 'modal' => "x' + evil() + '", 'row' => '1']]);
    }

    public function test_modal_pick_baris_nol_atau_bukan_angka_ditolak(): void
    {
        foreach (['0', 'abc', '-1', '1.5', '1000'] as $bad) {
            try {
                $this->generate([['action' => 'modalPick', 'modal' => 'modal_supplier', 'row' => $bad]]);
                $this->fail("Baris '{$bad}' seharusnya ditolak.");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('Langkah 1', $e->getMessage());
            }
        }
    }

    public function test_aksi_close_swal(): void
    {
        $this->assertSame(
            "await page.locator('.swal2-confirm').first().click();",
            $this->line(['action' => 'closeSwal'])
        );
    }

    public function test_aksi_save_var(): void
    {
        $this->assertSame(
            "const noPo = await page.getByLabel('No PO').inputValue();",
            $this->line(['action' => 'saveVar', 'variable' => 'noPo', 'label' => 'No PO'])
        );
    }

    public function test_nama_variabel_tidak_valid_ditolak(): void
    {
        foreach (['1abc', 'no po', 'a-b', "a'; evil(); //", 'page', 'const', 'login', ''] as $bad) {
            try {
                $this->generate([['action' => 'saveVar', 'variable' => $bad, 'label' => 'No PO']]);
                $this->fail("Nama variabel '{$bad}' seharusnya ditolak.");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('Langkah 1', $e->getMessage());
            }
        }
    }

    public function test_nama_variabel_kembar_ditolak(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Langkah 2');

        $this->generate([
            ['action' => 'saveVar', 'variable' => 'noPo', 'label' => 'No PO'],
            ['action' => 'saveVar', 'variable' => 'noPo', 'label' => 'Kode'],
        ]);
    }

    public function test_nama_variabel_boleh_sama_di_skenario_berbeda(): void
    {
        $step = [['action' => 'saveVar', 'variable' => 'noPo', 'label' => 'No PO']];
        $generator = new SpecGenerator();

        $first = $generator->generate(new TestBuilder(['name' => 'A', 'steps' => $step]));
        $second = $generator->generate(new TestBuilder(['name' => 'B', 'steps' => $step]));

        $this->assertStringContainsString('const noPo', $first);
        $this->assertStringContainsString('const noPo', $second);
    }

    public function test_semua_aksi_di_config_punya_group_dan_label(): void
    {
        foreach (config('builder_actions') as $key => $def) {
            $this->assertNotEmpty($def['label'], "{$key}: label kosong");
            $this->assertContains($def['group'], ['Dasar', 'ERP'], "{$key}: group salah");
            $this->assertIsArray($def['fields'], "{$key}: fields harus array");
        }
    }

    // ---- Nama file ----

    public function test_nama_file_selalu_diawali_builder_dan_aman(): void
    {
        $this->assertSame('builder-buat-order-pembelian.spec.ts', SpecGenerator::makeFileName('Buat Order Pembelian'));
        $this->assertSame('builder-passwd.spec.ts', SpecGenerator::makeFileName('../../etc/passwd'));
        $this->assertSame('builder-skenario.spec.ts', SpecGenerator::makeFileName('!!!'));
    }
}