<?php

namespace App\Services;

use App\Models\TestBuilder;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Mengubah JSON langkah (TestBuilder->steps) menjadi kode Playwright (.spec.ts).
 * Hanya membuat teks. Tidak menulis file, tidak menjalankan Sync.
 */
class SpecGenerator
{
    private const INDENT = '  ';

    /** @var array<string, array> */
    private array $actions;

    public function __construct(?array $actions = null)
    {
        $this->actions = $actions ?? config('builder_actions', []);
    }

    public function generate(TestBuilder $b): string
    {
        $lines = [];
        foreach ($b->steps ?? [] as $i => $step) {
            $lines[] = self::INDENT . $this->renderStep($step, $i + 1);
        }

        $title = trim($b->name . ' ' . ($b->tags ?? ''));

        $head = [
            '// File ini dibuat otomatis oleh Pembuat Skenario. Jangan diedit manual.',
            "import { test, expect } from '@playwright/test';",
            "import { login, waitForLoading, fillSelect2 } from '../utils/helpers';",
            "const baseUrl = process.env.BASE_URL || '';",
            'test(' . $this->jsString($title) . ', async ({ page }) => {',
        ];

        return implode("\n", array_merge($head, $lines, ['});'])) . "\n";
    }

    /**
     * Nama file aman: builder-<slug>.spec.ts
     * Jangan pernah pakai nama file langsung dari input user.
     */
    public static function makeFileName(string $name): string
    {
        $slug = Str::slug(basename(str_replace('\\', '/', $name)));

        return 'builder-' . ($slug !== '' ? $slug : 'skenario') . '.spec.ts';
    }

    /** Daftar aksi untuk dropdown di form: [kunci => ['label', 'fields']] */
    public function actionOptions(): array
    {
        $out = [];
        foreach ($this->actions as $key => $def) {
            $out[$key] = ['label' => $def['label'], 'fields' => $def['fields']];
        }

        return $out;
    }

    private function renderStep(array $step, int $no): string
    {
        $key = $step['action'] ?? null;

        if (!is_string($key) || !isset($this->actions[$key])) {
            throw new InvalidArgumentException("Langkah {$no}: aksi tidak dikenal.");
        }

        $def = $this->actions[$key];
        $types = $def['types'] ?? [];
        $replace = [];

        foreach (array_keys($def['fields']) as $field) {
            $raw = $step[$field] ?? '';
            $raw = is_scalar($raw) ? (string) $raw : '';

            $replace['{' . $field . '}'] = ($types[$field] ?? 'string') === 'ms'
                ? $this->milliseconds($raw, $no)
                : $this->jsValue($raw);
        }

        // strtr: ganti sekali jalan. Isian user tidak diproses ulang.
        return strtr($def['template'], $replace);
    }

    /** Teks user -> ekspresi JS. {waktu} -> Date.now() */
    private function jsValue(string $raw): string
    {
        if (!str_contains($raw, '{waktu}')) {
            return $this->jsString($raw);
        }

        $parts = explode('{waktu}', $raw);
        $last = count($parts) - 1;
        $segments = [];

        foreach ($parts as $i => $part) {
            if ($part !== '') {
                $segments[] = $this->jsString($part);
            }
            if ($i < $last) {
                $segments[] = 'Date.now()';
            }
        }

        if ($segments === ['Date.now()']) {
            return 'String(Date.now())';
        }
        if ($segments[0] === 'Date.now()') {
            array_unshift($segments, "''"); // cegah angka + angka
        }

        return implode(' + ', $segments);
    }

    /**
     * String JS dengan tanda kutip tunggal.
     * Escape lewat json_encode, lalu diubah ke gaya '...' agar sama dengan contoh.
     */
    private function jsString(string $raw): string
    {
        $json = json_encode($raw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $inner = substr($json, 1, -1);

        $inner = preg_replace_callback('/\\\\.|\'/s', function ($m) {
            return match ($m[0]) {
                '\\"' => '"',
                "'" => "\\'",
                default => $m[0],
            };
        }, $inner);

        return "'" . $inner . "'";
    }

    private function milliseconds(string $raw, int $no): string
    {
        if (!is_numeric($raw) || (float) $raw < 0) {
            throw new InvalidArgumentException("Langkah {$no}: detik harus angka >= 0.");
        }

        return (string) (int) round((float) $raw * 1000);
    }
}