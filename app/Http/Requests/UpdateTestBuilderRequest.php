<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class UpdateTestBuilderRequest extends StoreTestBuilderRequest
{
    public function rules(): array
    {
        $current = $this->route('test_builder') ?? $this->route('testBuilder');

        return array_merge(parent::rules(), [
            'file_name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('test_builders', 'file_name')->ignore($current),
            ],
        ]);
    }
}
