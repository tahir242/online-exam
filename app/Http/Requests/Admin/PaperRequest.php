<?php

namespace App\Http\Requests\Admin;

use App\Models\Paper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PaperRequest extends FormRequest
{
    public function authorize(): bool
    {
        $paper = $this->route('paper');

        return $paper ? $this->user()->can('update', $paper) : $this->user()->can('create', Paper::class);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'shuffle_questions' => $this->boolean('shuffle_questions'),
            'shuffle_options' => $this->boolean('shuffle_options'),
        ]);
    }

    public function rules(): array
    {
        $paper = $this->route('paper');

        return [
            'title' => ['required', 'string', 'max:255'],
            // The code identifies all versions of a paper, so it is only chosen when a paper is created.
            'code' => $paper ? ['exclude'] : ['required', 'string', 'max:40', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/', Rule::unique('papers', 'code')],
            'course_id' => ['nullable', 'integer', Rule::exists('courses', 'id')->whereNull('deleted_at')],
            'description' => ['nullable', 'string', 'max:2000'],
            'instructions' => ['nullable', 'string', 'max:50000'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'total_marks' => ['required', 'numeric', 'min:0.5', 'max:100000'],
            'questions_per_candidate' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'shuffle_questions' => ['boolean'],
            'shuffle_options' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.regex' => 'Use capital letters, numbers, dot, dash or underscore (e.g. PHARM-101-MID).',
            'code.unique' => 'Another paper already uses this code. Each paper code is unique; versions of a paper share it.',
        ];
    }

    public function paperData(): array
    {
        $data = $this->safe()->all();
        $data['questions_per_candidate'] = $data['questions_per_candidate'] ?? null;

        return $data;
    }
}
