<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class BulkHolidayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'holidays' => ['required', 'array', 'min:1'],
            'holidays.*.name' => ['required', 'string', 'max:255'],
            'holidays.*.date' => ['required', 'date'],
            'holidays.*.description' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'year.required' => 'Tahun wajib diisi.',
            'year.integer' => 'Tahun harus berupa angka.',
            'year.min' => 'Tahun minimal 2000.',
            'year.max' => 'Tahun maksimal 2100.',
            'holidays.required' => 'Minimal satu libur wajib ditambahkan.',
            'holidays.array' => 'Daftar libur tidak valid.',
            'holidays.min' => 'Minimal satu libur wajib ditambahkan.',
            'holidays.*.name.required' => 'Nama libur wajib diisi.',
            'holidays.*.name.max' => 'Nama libur maksimal 255 karakter.',
            'holidays.*.date.required' => 'Tanggal libur wajib diisi.',
            'holidays.*.date.date' => 'Format tanggal libur tidak valid.',
            'holidays.*.description.max' => 'Keterangan maksimal 500 karakter.',
        ];
    }
}
