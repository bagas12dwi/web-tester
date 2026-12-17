<?php

namespace Tests\Unit;

use App\Models\TestBuilder;
use App\Services\SpecGenerator;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SpecGeneratorTest extends TestCase
{
    protected SpecGenerator $generator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->generator = new SpecGenerator();
    }

    /**
     * Helper untuk membuat instance TestBuilder tanpa menyimpan ke database.
     */
    private function makeBuilder(array $steps, string $name = 'Skenario Uji', ?string $tags = '@smoke'): TestBuilder
    {
        $builder = new TestBuilder();
        $builder->name = $name;
        $builder->tags = $tags;
        $builder->file_name = 'builder-skenario-uji.spec.ts';
        $builder->steps = $steps;

        return $builder;
    }

    #[Test]
    public function it_generates_login_action(): void
    {
        $builder = $this->makeBuilder([
            ['action' => 'login'],
        ]);

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString('await login(page);', $code);
    }

    #[Test]
    public function it_generates_goto_action(): void
    {
        $builder = $this->makeBuilder([
            ['action' => 'goto', 'url' => '/purchasing/order'],
        ]);

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString("await page.goto(baseUrl + '/purchasing/order');", $code);
    }

    #[Test]
    public function it_generates_wait_loading_action(): void
    {
        $builder = $this->makeBuilder([
            ['action' => 'waitLoading'],
        ]);

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString('await waitForLoading(page);', $code);
    }

    #[Test]
    public function it_generates_click_button_action(): void
    {
        $builder = $this->makeBuilder([
            ['action' => 'clickButton', 'text' => 'Simpan'],
        ]);

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString("await page.getByRole('button', { name: 'Simpan' }).click();", $code);
    }

    #[Test]
    public function it_generates_click_text_action(): void
    {
        $builder = $this->makeBuilder([
            ['action' => 'clickText', 'text' => 'Pembelian'],
        ]);

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString("await page.getByText('Pembelian').first().click();", $code);
    }

    #[Test]
    public function it_generates_fill_action(): void
    {
        $builder = $this->makeBuilder([
            ['action' => 'fill', 'label' => 'Keterangan', 'value' => 'Catatan Order'],
        ]);

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString("await page.getByLabel('Keterangan').fill('Catatan Order');", $code);
    }

    #[Test]
    public function it_generates_select_dropdown_action(): void
    {
        $builder = $this->makeBuilder([
            ['action' => 'select', 'label' => 'Gudang', 'option' => 'Pusat'],
        ]);

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString("await page.getByLabel('Gudang').selectOption({ label: 'Pusat' });", $code);
    }

    #[Test]
    public function it_generates_check_checkbox_action(): void
    {
        $builder = $this->makeBuilder([
            ['action' => 'check', 'label' => 'Aktif'],
        ]);

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString("await page.getByLabel('Aktif').check();", $code);
    }

    #[Test]
    public function it_generates_see_text_action(): void
    {
        $builder = $this->makeBuilder([
            ['action' => 'seeText', 'text' => 'Berhasil'],
        ]);

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString("await expect(page.getByText('Berhasil').first()).toBeVisible();", $code);
    }

    #[Test]
    public function it_generates_wait_timeout_action(): void
    {
        $builder = $this->makeBuilder([
            ['action' => 'wait', 'seconds' => 2],
        ]);

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString('await page.waitForTimeout(2000);', $code);
    }

    #[Test]
    public function it_safely_escapes_quotes_in_user_input(): void
    {
        $builder = $this->makeBuilder([
            ['action' => 'fill', 'label' => 'Nama Supplier', 'value' => 'Toko "Maju"'],
            ['action' => 'fill', 'label' => 'Hari Kirim', 'value' => "Jum'at"],
        ]);

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString("await page.getByLabel('Nama Supplier').fill('Toko \"Maju\"');", $code);
        $this->assertStringContainsString("await page.getByLabel('Hari Kirim').fill('Jum\\'at');", $code);
    }

    #[Test]
    public function it_replaces_waktu_placeholder_with_date_now(): void
    {
        $builder = $this->makeBuilder([
            ['action' => 'fill', 'label' => 'Keterangan', 'value' => 'E2E-{waktu}'],
        ]);

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString("await page.getByLabel('Keterangan').fill('E2E-' + Date.now());", $code);
    }

    #[Test]
    public function it_generates_complete_spec_file_matching_document_example(): void
    {
        $builder = $this->makeBuilder(
            steps: [
                ['action' => 'login'],
                ['action' => 'goto', 'url' => '/purchasing/order/create'],
                ['action' => 'waitLoading'],
                ['action' => 'fill', 'label' => 'Keterangan', 'value' => 'E2E-{waktu}'],
                ['action' => 'clickButton', 'text' => 'Simpan'],
                ['action' => 'seeText', 'text' => 'Berhasil'],
            ],
            name: 'Buat Order Pembelian',
            tags: '@purchasing'
        );

        $code = $this->generator->generate($builder);

        $this->assertStringContainsString('// File ini dibuat otomatis oleh Pembuat Skenario. Jangan diedit manual.', $code);
        $this->assertStringContainsString("import { test, expect } from '@playwright/test';", $code);
        $this->assertStringContainsString("import { login, waitForLoading, fillSelect2 } from '../utils/helpers';", $code);
        $this->assertStringContainsString("const baseUrl = process.env.BASE_URL || '';", $code);
        $this->assertStringContainsString("test('Buat Order Pembelian @purchasing', async ({ page }) => {", $code);
        $this->assertStringContainsString('await login(page);', $code);
        $this->assertStringContainsString("await page.goto(baseUrl + '/purchasing/order/create');", $code);
        $this->assertStringContainsString('await waitForLoading(page);', $code);
        $this->assertStringContainsString("await page.getByLabel('Keterangan').fill('E2E-' + Date.now());", $code);
        $this->assertStringContainsString("await page.getByRole('button', { name: 'Simpan' }).click();", $code);
        $this->assertStringContainsString("await expect(page.getByText('Berhasil').first()).toBeVisible();", $code);
    }
}
