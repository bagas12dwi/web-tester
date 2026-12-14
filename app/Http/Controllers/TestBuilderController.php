<?php

namespace App\Http\Controllers;

use App\Models\TestBuilder;
use App\Services\SpecGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Pembuat Skenario: form langkah -> JSON -> file builder-*.spec.ts -> Sync.
 * Extends TestCatalogController supaya bisa memanggil performSync().
 */
class TestBuilderController extends TestCatalogController
{
    private const MAX_STEPS = 200;
    private const MAX_FIELD_LENGTH = 500;
    private const TAGS_REGEX = '/^@[\w-]+(\s+@[\w-]+)*$/';
    // Run per-case memakai --grep=<judul> (regex). Karakter ini membuat judul tidak cocok dirinya sendiri.
    private const NAME_REGEX = '/^[^()\[\]{}+*?|^$\\\\]+$/u';

    public function __construct(private SpecGenerator $generator)
    {
    }

    public function index()
    {
        $builders = TestBuilder::with('user')->latest('updated_at')->get();

        return view('test_builders.index', compact('builders'));
    }

    public function create()
    {
        return view('test_builders.create', [
            'builder' => new TestBuilder(),
            'actions' => $this->actionList(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $builder = new TestBuilder($data);
        $builder->user_id = $request->user()->id;

        $code = $this->render($builder); // gagal di sini = belum ada yang tersimpan

        $builder->save();
        $this->writeSpec($builder, $code);

        return $this->finish("Skenario '{$builder->name}' berhasil dibuat");
    }

    public function edit(TestBuilder $testbuilder)
    {
        return view('test_builders.edit', [
            'builder' => $testbuilder,
            'actions' => $this->actionList(),
        ]);
    }

    public function update(Request $request, TestBuilder $testbuilder)
    {
        $data = $this->validated($request, $testbuilder);
        $oldFile = $testbuilder->file_name;

        $testbuilder->fill($data);
        $code = $this->render($testbuilder);

        $testbuilder->save();

        // Nama berubah -> file lama dihapus supaya tidak jadi test yatim
        if ($oldFile !== $testbuilder->file_name) {
            $this->deleteSpecFile($oldFile);
        }
        $this->writeSpec($testbuilder, $code);

        return $this->finish("Skenario '{$testbuilder->name}' berhasil diperbarui");
    }

    public function destroy(TestBuilder $testbuilder)
    {
        $name = $testbuilder->name;

        $this->deleteSpecFile($testbuilder->file_name);
        $testbuilder->delete();

        return $this->finish("Skenario '{$name}' berhasil dihapus");
    }

    /** Tombol "Lihat kode": hasilkan kode dari form, tanpa menyimpan apa pun. */
    public function preview(Request $request): JsonResponse
    {
        $request->validate([
            'name' => ['nullable', 'string', 'max:255', 'regex:' . self::NAME_REGEX],
            'tags' => ['nullable', 'string', 'max:255', 'regex:' . self::TAGS_REGEX],
            'steps' => ['required', 'string'],
        ], $this->messages());

        $builder = new TestBuilder([
            'name' => trim((string) $request->input('name')) ?: 'Skenario tanpa nama',
            'tags' => trim((string) $request->input('tags')) ?: null,
            'steps' => $this->parseSteps($request->input('steps')),
        ]);

        return response()->json(['code' => $this->render($builder)]);
    }

    // ------------------------------------------------------------------

    private function validated(Request $request, ?TestBuilder $current = null): array
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:' . self::NAME_REGEX],
            'tags' => ['nullable', 'string', 'max:255', 'regex:' . self::TAGS_REGEX],
            'steps' => ['required', 'string'],
        ], $this->messages());

        $name = trim($request->input('name'));
        $fileName = SpecGenerator::makeFileName($name);

        $taken = TestBuilder::where('file_name', $fileName)
            ->when($current, fn ($q) => $q->where('id', '!=', $current->id))
            ->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'name' => 'Nama skenario ini sudah dipakai (menghasilkan file yang sama). Pakai nama lain.',
            ]);
        }

        return [
            'name' => $name,
            'tags' => trim((string) $request->input('tags')) ?: null,
            'file_name' => $fileName,
            'steps' => $this->parseSteps($request->input('steps')),
        ];
    }

    /**
     * JSON dari form -> array langkah yang bersih.
     * Hanya aksi dan kolom yang ada di config yang lolos. Sisanya dibuang.
     */
    private function parseSteps(string $json): array
    {
        $raw = json_decode($json, true);

        if (!is_array($raw) || $raw === [] || !array_is_list($raw)) {
            $this->failSteps('Tambahkan minimal satu langkah.');
        }
        if (count($raw) > self::MAX_STEPS) {
            $this->failSteps('Maksimal ' . self::MAX_STEPS . ' langkah.');
        }

        $actions = config('builder_actions', []);
        $clean = [];

        foreach ($raw as $i => $step) {
            $no = $i + 1;
            $key = is_array($step) ? ($step['action'] ?? null) : null;

            if (!is_string($key) || !isset($actions[$key])) {
                $this->failSteps("Langkah {$no}: pilih aksi.");
            }

            $out = ['action' => $key];

            foreach ($actions[$key]['fields'] as $field => $label) {
                $value = $step[$field] ?? '';
                $value = is_scalar($value) ? trim((string) $value) : '';

                if ($value === '') {
                    $this->failSteps("Langkah {$no}: kolom \"{$label}\" wajib diisi.");
                }
                if (mb_strlen($value) > self::MAX_FIELD_LENGTH) {
                    $this->failSteps("Langkah {$no}: kolom \"{$label}\" terlalu panjang.");
                }
                if (($actions[$key]['types'][$field] ?? null) === 'ms'
                    && (!is_numeric($value) || (float) $value < 0 || (float) $value > 600)) {
                    $this->failSteps("Langkah {$no}: \"{$label}\" harus angka 0 sampai 600.");
                }

                $out[$field] = $value;
            }

            $clean[] = $out;
        }

        return $clean;
    }

    private function failSteps(string $message): never
    {
        throw ValidationException::withMessages(['steps' => $message]);
    }

    private function render(TestBuilder $builder): string
    {
        try {
            return $this->generator->generate($builder);
        } catch (InvalidArgumentException $e) {
            $this->failSteps($e->getMessage());
        }
    }

    private function writeSpec(TestBuilder $builder, string $code): void
    {
        File::ensureDirectoryExists(base_path('tests-e2e/specs'), 0755);
        File::put(base_path('tests-e2e/specs/' . basename($builder->file_name)), $code);
    }

    private function deleteSpecFile(string $fileName): void
    {
        // Hanya file builder-*. File buatan developer tidak boleh tersentuh.
        $fileName = basename($fileName);

        if (str_starts_with($fileName, 'builder-')) {
            File::delete(base_path('tests-e2e/specs/' . $fileName));
        }
    }

    /** Sync katalog (sekaligus membersihkan suite usang), lalu kembali ke daftar. */
    private function finish(string $message)
    {
        $sync = $this->performSync();

        if ($sync['success']) {
            return redirect()->route('testbuilders.index')
                ->with('success', $message . ' dan disinkronkan ke katalog.');
        }

        return redirect()->route('testbuilders.index')
            ->with('warning', $message . ', tetapi sinkronisasi katalog gagal: ' . $sync['message']);
    }

    /** Daftar aksi untuk Alpine: [{key, label, group, fields: [{key, label, placeholder}]}] */
    private function actionList(): array
    {
        $list = [];

        foreach (config('builder_actions', []) as $key => $def) {
            $fields = [];
            foreach ($def['fields'] as $fieldKey => $label) {
                $fields[] = [
                    'key' => $fieldKey,
                    'label' => $label,
                    'placeholder' => $def['placeholders'][$fieldKey] ?? '',
                ];
            }
            $list[] = [
                'key' => $key,
                'label' => $def['label'],
                'group' => $def['group'] ?? 'Dasar',
                'fields' => $fields,
            ];
        }

        return $list;
    }

    private function messages(): array
    {
        return [
            'name.required' => 'Nama skenario wajib diisi.',
            'name.regex' => 'Nama tidak boleh memuat ( ) [ ] { } + * ? | ^ $ \\ karena merusak pencarian test saat Run.',
            'tags.regex' => 'Format tag: @purchasing @smoke (diawali @, dipisah spasi).',
            'steps.required' => 'Tambahkan minimal satu langkah.',
        ];
    }
}