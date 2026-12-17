<?php

namespace App\Http\Requests;

use App\Services\SpecGenerator;

class StoreTestBuilderRequest extends PreviewTestBuilderRequest
{
    public function validationData(): array
    {
        $data = parent::validationData();

        if (!empty($data['file_name'])) {
            $data['file_name'] = app(SpecGenerator::class)->sanitizeFileName($data['file_name']);
        }

        return $data;
    }

    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'name'      => 'required|string|max:255',
            'file_name' => 'required|string|max:255|unique:test_builders,file_name',
        ]);
    }
}
