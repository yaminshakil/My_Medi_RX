<?php

namespace App\Http\Requests\Hospital;

use App\Enums\PatientDocumentCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePatientDocumentRequest extends FormRequest
{
    public const MAX_FILE_KILOBYTES = 20480;

    /**
     * Which hospital and patient the user may act on is decided by the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'hospital_id'   => ['nullable', 'integer'],
            'lookup'        => ['nullable', 'string', 'max:100'],
            'category'      => ['required', Rule::enum(PatientDocumentCategory::class)],
            'title'         => ['required', 'string', 'max:150'],
            'document_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes'         => ['nullable', 'string', 'max:1000'],
            'file'          => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:'.self::MAX_FILE_KILOBYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category.required'             => 'Choose what kind of document this is.',
            'title.required'                => 'Give the document a title, e.g. "CBC" or "Chest X-ray".',
            'document_date.before_or_equal' => 'The report date cannot be in the future.',
            'file.required'                 => 'Choose a file to upload.',
            'file.mimes'                    => 'Upload a PDF or an image (JPG, PNG or WebP).',
            'file.max'                      => 'The file must be 20 MB or smaller.',
        ];
    }
}
