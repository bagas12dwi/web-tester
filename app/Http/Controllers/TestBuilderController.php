<?php

namespace App\Http\Controllers;

use App\Http\Requests\PreviewTestBuilderRequest;
use App\Http\Requests\StoreTestBuilderRequest;
use App\Http\Requests\UpdateTestBuilderRequest;
use App\Models\TestBuilder;
use App\Services\SpecGenerator;
use Illuminate\Support\Facades\File;
use Illuminate\Http\Request;

class TestBuilderController extends TestCatalogController
{
    public function __construct(protected SpecGenerator $specGenerator) {}

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $builders = TestBuilder::latest()->get();

        return view('test_builders.index', compact('builders'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $oldSteps = json_decode((string) old('steps', ''), true);

        $actions = collect(config('builder_action'))
            ->map(fn (array $action) => [
                'label'  => $action['label'],
                'fields' => $action['fields'],
            ])
            ->all();

        $builderConfig = [
            'actions'    => $actions,
            'name'       => old('name', ''),
            'tags'       => preg_split('/\s+/', (string) old('tags', ''), -1, PREG_SPLIT_NO_EMPTY),
            'steps'      => is_array($oldSteps) && count($oldSteps) ? array_values($oldSteps) : [['action' => 'login']],
            'previewUrl' => route('test-builders.preview'),
            'csrf'       => csrf_token(),
        ];

        return view('test_builders.create', compact('actions', 'builderConfig'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreTestBuilderRequest $request)
    {
        $testBuilder = TestBuilder::create($request->validated() + ['user_id' => auth()->id()]);

        $fileName = $this->specGenerator->saveSpecFile($testBuilder);
        $syncResult = $this->performSync();

        $message = "Skenario pengujian '{$fileName}' berhasil dibuat";
        $message .= $syncResult['success']
            ? ' dan disinkronkan ke katalog pengujian.'
            : ', namun sinkronisasi katalog mencatat: ' . $syncResult['message'];

        return redirect()
            ->route('test-builders.index')
            ->with($syncResult['success'] ? 'success' : 'warning', $message);
    }

    public function preview(PreviewTestBuilderRequest $request)
    {
        $builder = (new TestBuilder)->forceFill($request->validated());

        return response()->json(['code' => $this->specGenerator->generate($builder)]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Request $request, TestBuilder $testBuilder)
    {
        $backUrl = $this->backUrl($request);
        $rawTags = old('tags', $testBuilder->tags);
        $rawTags = is_array($rawTags) ? implode(' ', $rawTags) : (string) $rawTags;
        preg_match_all('/[^\s@,\[\]"]+/', $rawTags, $matches);

        return view('test_builders.edit', [
            'backUrl'       => $backUrl,
            'testBuilder'   => $testBuilder,
            'actions'       => config('builder_action'),
            'builderConfig' => [
                'actions'       => config('builder_action'),
                'name'          => old('name', $testBuilder->name),
                'fileName'      => $testBuilder->file_name,
                'tags'          => array_map(fn ($tag) => '@' . $tag, $matches[0]),
                'steps'         => json_decode((string) old('steps'), true) ?: $testBuilder->steps,
                'previewUrl'    => route('test-builders.preview'),
                'csrf'          => csrf_token(),
            ],
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateTestBuilderRequest $request, TestBuilder $testBuilder)
    {
        // file_name terkunci: abaikan nilai dari form, walaupun readonly diakali
        $testBuilder->update($request->safe()->except('file_name'));

        // Timpa file .spec.ts yang sama dengan isi terbaru
        $fileName = $this->specGenerator->saveSpecFile($testBuilder);
        $syncResult = $this->performSync();

        $message = "Skenario pengujian '{$fileName}' berhasil diperbarui";
        $message .= $syncResult['success']
            ? ' dan disinkronkan ke katalog pengujian.'
            : ', namun sinkronisasi katalog mencatat: ' . $syncResult['message'];

        return redirect()
            ->to($this->backUrl($request))
            ->with($syncResult['success'] ? 'success' : 'warning', $message);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(TestBuilder $testBuilder)
    {
        $path = base_path('tests-e2e/specs/' . $testBuilder->file_name);

        if (File::exists($path)) {
            File::delete($path);
            $testBuilder->delete();

            return redirect()->route('test-builders.index')->with('success', 'Skenario berhasil dihapus!');
        }

        return redirect()->route('test-builders.index')->with('error', 'Skenario gagal dihapus.');
    }

    private function backUrl(Request $request)
    {
        return $request->query('from') === 'catalog'
            ? route('tests.index')
            : route('test-builders.index');
    }
}
