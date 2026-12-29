<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class HolidayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_national' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama libur wajib diisi.',
            'name.max' => 'Nama libur maksimal 255 karakter.',
            'date.required' => 'Tanggal libur wajib diisi.',
            'date.date' => 'Format tanggal libur tidak valid.',
            'description.max' => 'Keterangan maksimal 500 karakter.',
        ];
    }
}
