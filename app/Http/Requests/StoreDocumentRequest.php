<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => [
                'bail',
                'required',
                'file',
                'max:10240',
                'mimes:pdf,docx',
                'extensions:pdf,docx',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value->guessExtension() !== strtolower($value->getClientOriginalExtension())) {
                        $fail('The file extension must match the file type.');
                    }
                },
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Please select a file.',
            'file.file' => 'The uploaded file is invalid.',
            'file.mimes' => 'Only PDF and DOCX files are allowed.',
            'file.extensions' => 'The file must have a PDF or DOCX extension.',
            'file.max' => 'The file size must not exceed 10 MB.',
            'file.uploaded' => 'The file could not be uploaded.',
        ];
    }
}