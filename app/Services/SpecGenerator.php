<?php

namespace App\Services;

use App\Models\TestBuilder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class SpecGenerator
{
    private const RESERVED_NAMES = [
        'page', 'baseUrl', 'test', 'expect', 'login', 'waitForLoading', 'fillSelect2',
        'process', 'Date', 'waktu', 'await', 'async', 'break', 'case', 'catch', 'class', 'const',
        'continue', 'debugger', 'default', 'delete', 'do', 'else', 'enum', 'export',
        'extends', 'false', 'finally', 'for', 'function', 'if', 'implements', 'import',
        'in', 'instanceof', 'interface', 'let', 'new', 'null', 'package', 'private',
        'protected', 'public', 'return', 'static', 'super', 'switch', 'this', 'throw',
        'true', 'try', 'typeof', 'var', 'void', 'while', 'with', 'yield', 'arguments', 'eval',
    ];

    public function generate(TestBuilder $b): string
    {
        $lines = [];
        $variables = [];
        $declared = [];

        foreach ($b->steps as $step) {
            $config = config('builder_action.' . $step['action']);

            if ($config === null) {
                throw new \InvalidArgumentException("Aksi tidak dikenal: {$step['action']}");
            }

            $replacements = [];
            $newVariable = null;

            // Hanya kolom yang terdaftar di config yang diproses
            foreach (array_keys($config['fields']) as $key) {
                $value = (string) ($step[$key] ?? '');

                if ($key === 'variable') {
                    $name = $this->toVariableName($value);
                    $jsName = $name;

                    // const tidak boleh dideklarasikan dua kali: noPo, noPo2, dst.
                    for ($i = 2; in_array($jsName, $declared, true); $i++) {
                        $jsName = $name . $i;
                    }

                    $newVariable = [$name, $jsName];
                    $replacements['{variable}'] = $jsName;

                    continue;
                }

                $replacements['{' . $key . '}'] = $this->formatValue($key, $value, $variables);
            }

            // strtr mengganti semua placeholder sekaligus, sehingga isian pengguna
            // yang berisi "{value}" dsb. tidak ikut diganti lagi
            $lines[] = '    ' . strtr($config['template'], $replacements);

            // Daftarkan setelah barisnya dibuat, agar baru bisa dipakai langkah berikutnya
            if ($newVariable !== null) {
                [$name, $jsName] = $newVariable;
                $variables[$name] = $jsName;
                $declared[] = $jsName;
            }
        }

        $body = implode("\n", $lines);

        $tags = array_map(fn ($tag) => '@' . $tag, (array) $b->tags);
        $title = $this->toSingleQuotedJsString(trim($b->name . ' ' . implode(' ', $tags)));

        return <<<TS
// File ini dibuat otomatis oleh Pembuat Skenario. Jangan diedit manual.
import { test, expect } from '@playwright/test';
import { login, waitForLoading, fillSelect2 } from '../utils/helpers';

const baseUrl = process.env.BASE_URL || '';

test({$title}, async ({ page }) => {
{$body}
});
TS;
    }

    private function formatValue(string $key, string $value, array $variables): string
    {
        if ($key === 'seconds') {
            return (string) (int) round((float) $value * 1000);
        }

        if ($key === 'row') {
            // Pengguna menghitung dari 1, nth() di Playwright dari 0
            return (string) max(0, (int) $value - 1);
        }

        $parts = preg_split('/(\{[^{}]+\})/', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
        $expressions = [];
        $literal = '';

        foreach ($parts as $part) {
            $expression = $this->toExpression($part, $variables);

            if ($expression === null) {
                $literal .= $part;

                continue;
            }

            if ($literal !== '') {
                $expressions[] = $this->toSingleQuotedJsString($literal);
                $literal = '';
            }

            $expressions[] = $expression;
        }

        if ($literal !== '') {
            $expressions[] = $this->toSingleQuotedJsString($literal);
        }

        if ($expressions === []) {
            return "''";
        }

        // fill() dkk. butuh string, sedangkan Date.now() menghasilkan angka
        if ($expressions === ['Date.now()']) {
            return 'String(Date.now())';
        }

        return implode(' + ', $expressions);
    }

    /** Ubah {waktu} atau {namaVariabel} menjadi kode. Null berarti teks biasa. */
    private function toExpression(string $part, array $variables): ?string
    {
        if (!preg_match('/^\{([^{}]+)\}$/', $part, $match)) {
            return null;
        }

        if ($match[1] === 'waktu') {
            return 'Date.now()';
        }

        return $variables[$this->toVariableName($match[1])] ?? null;
    }

    /** Nama variabel tidak bisa di-json_encode, jadi disaring ketat di sini. */
    private function toVariableName(string $raw): string
    {
        $name = Str::camel(trim(preg_replace('/[^A-Za-z0-9_]+/', ' ', $raw)));

        if ($name === '') {
            return 'nilai';
        }

        if (ctype_digit($name[0])) {
            return 'nilai' . $name;
        }

        return in_array($name, self::RESERVED_NAMES, true) ? $name . 'Value' : $name;
    }

    private function toSingleQuotedJsString(string $text): string
    {
        $json = json_encode($text, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $inner = substr($json, 1, -1);
        $inner = str_replace(['\"', "'"], ['"', "\\'"], $inner);

        return "'" . $inner . "'";
    }

    public function saveSpecFile(TestBuilder $b): string
    {
        $cleanFileName = $this->sanitizeFileName($b->file_name);
        $path = base_path('tests-e2e/specs/' . $cleanFileName);

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $this->generate($b));

        return $cleanFileName;
    }

    public function sanitizeFileName(string $rawName): string
    {
        $base = Str::before(basename($rawName), '.');
        $slug = Str::replaceStart('builder-', '', Str::slug($base));

        if (empty($slug)) {
            $slug = 'skenario-' . time();
        }

        return 'builder-' . $slug . '.spec.ts';
    }
}
