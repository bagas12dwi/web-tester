<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PreviewTestBuilderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function validationData(): array
    {
        $data = $this->all();
        $tags = $data['tags'] ?? '';

        $data['tags'] = array_values(array_unique(preg_split(
            '/[\s,@]+/', is_array($tags) ? implode(' ', $tags) : $tags, -1, PREG_SPLIT_NO_EMPTY
        )));

        if (is_string($data['steps'] ?? null)) {
            $data['steps'] = json_decode($data['steps'], true);
        }

        return $data;
    }

    public function rules(): array
    {
        $actions = config('builder_action');

        $rules = [
            'name'      => 'nullable|string|max:255',
            'tags'      => 'present|array',
            'tags.*'    => 'string|max:50',
            'steps'     => 'required|array|min:1',
        ];

        foreach ($this->validationData()['steps'] ?? [] as $i => $step) {
            $key = $step['action'] ?? '';
            $rules["steps.$i.action"] = 'required|in:' . implode(',', array_keys($actions));

            foreach (array_keys($actions[$key]['fields'] ?? []) as $field) {
                $rules["steps.$i.$field"] = 'required|string';
            }
        }

        return $rules;
    }
}
