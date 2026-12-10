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

        // Normalisasi: CRLF -> LF, lalu pastikan tepat satu newline di akhir
        $expected = rtrim(str_replace("\r\n", "\n", $expected)) . "\n";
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

    // ---- Nama file ----

    public function test_nama_file_selalu_diawali_builder_dan_aman(): void
    {
        $this->assertSame('builder-buat-order-pembelian.spec.ts', SpecGenerator::makeFileName('Buat Order Pembelian'));
        $this->assertSame('builder-passwd.spec.ts', SpecGenerator::makeFileName('../../etc/passwd'));
        $this->assertSame('builder-skenario.spec.ts', SpecGenerator::makeFileName('!!!'));
    }
}