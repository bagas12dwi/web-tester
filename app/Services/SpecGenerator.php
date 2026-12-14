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

    /** Nama yang tidak boleh jadi nama variabel (kata kunci JS + nama di kepala file). */
    private const RESERVED = [
        'test', 'expect', 'page', 'baseUrl', 'login', 'waitForLoading', 'fillSelect2',
        'process', 'window', 'document', 'console', 'Date', 'String', 'Math', 'JSON',
        'Object', 'Array', 'Number', 'undefined', 'NaN', 'Infinity',
        'await', 'async', 'break', 'case', 'catch', 'class', 'const', 'continue',
        'debugger', 'default', 'delete', 'do', 'else', 'enum', 'export', 'extends',
        'false', 'finally', 'for', 'function', 'if', 'import', 'in', 'instanceof',
        'new', 'null', 'return', 'super', 'switch', 'this', 'throw', 'true', 'try',
        'typeof', 'var', 'void', 'while', 'with', 'yield', 'let', 'static',
        'implements', 'interface', 'package', 'private', 'protected', 'public',
        'of', 'type', 'as', 'any',
    ];

    /** @var array<string, array> */
    private array $actions;

    /** Nama variabel yang sudah dipakai di skenario yang sedang dibuat. */
    private array $declared = [];

    public function __construct(?array $actions = null)
    {
        $this->actions = $actions ?? config('builder_actions', []);
    }

    public function generate(TestBuilder $b): string
    {
        $this->declared = [];
        $lines = [];
        foreach ($b->steps ?? [] as $i => $step) {
            // Aksi boleh menghasilkan beberapa baris: semua baris ikut diindentasi
            $lines[] = self::INDENT . str_replace("\n", "\n" . self::INDENT, $this->renderStep($step, $i + 1));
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

        foreach ($def['fields'] as $field => $label) {
            $raw = $step[$field] ?? '';
            $raw = is_scalar($raw) ? (string) $raw : '';

            $replace['{' . $field . '}'] = $this->literal($types[$field] ?? 'string', $raw, $no, $label);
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

    /** Isian user -> potongan kode JS yang aman, sesuai tipe kolom. */
    private function literal(string $type, string $raw, int $no, string $label): string
    {
        return match ($type) {
            'ms' => $this->milliseconds($raw, $no),
            'index' => $this->rowIndex($raw, $no, $label),
            'identifier' => $this->identifier($raw, $no, $label),
            'token' => $this->token($raw, $no, $label),
            default => $this->jsValue($raw),
        };
    }

    private function milliseconds(string $raw, int $no): string
    {
        if (!is_numeric($raw) || (float) $raw < 0) {
            throw new InvalidArgumentException("Langkah {$no}: detik harus angka >= 0.");
        }

        return (string) (int) round((float) $raw * 1000);
    }

    /** Nomor baris mulai 1 (bahasa user) -> indeks mulai 0 (Playwright .nth). */
    private function rowIndex(string $raw, int $no, string $label): string
    {
        if (!preg_match('/^[1-9][0-9]{0,2}$/', $raw)) {
            throw new InvalidArgumentException("Langkah {$no}: \"{$label}\" harus bilangan bulat 1 sampai 999.");
        }

        return (string) ((int) $raw - 1);
    }

    /** Nama variabel. Dimasukkan mentah ke kode, jadi pola dijaga ketat. */
    private function identifier(string $raw, int $no, string $label): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,39}$/', $raw)) {
            throw new InvalidArgumentException(
                "Langkah {$no}: \"{$label}\" hanya boleh huruf, angka, dan _ (tidak boleh diawali angka)."
            );
        }
        if (in_array($raw, self::RESERVED, true)) {
            throw new InvalidArgumentException("Langkah {$no}: nama variabel \"{$raw}\" tidak boleh dipakai. Pilih nama lain.");
        }
        if (isset($this->declared[$raw])) {
            throw new InvalidArgumentException("Langkah {$no}: nama variabel \"{$raw}\" sudah dipakai di langkah {$this->declared[$raw]}.");
        }

        $this->declared[$raw] = $no;

        return $raw;
    }

    /** Teks pendek tanpa spasi/simbol (contoh: nama modal). */
    private function token(string $raw, int $no, string $label): string
    {
        if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/', $raw)) {
            throw new InvalidArgumentException(
                "Langkah {$no}: \"{$label}\" hanya boleh huruf, angka, _ dan - (tanpa spasi)."
            );
        }

        return $this->jsString($raw);
    }
}