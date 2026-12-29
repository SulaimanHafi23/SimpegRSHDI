<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Public endpoint
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'login' => [
                'required',
                'string',
            ],
            'password' => [
                'required',
                'string',
            ],
            'remember_me' => [
                'nullable',
                'boolean',
            ],
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'login.required' => 'Nama pengguna atau email harus diisi.',
            'password.required' => 'Kata sandi harus diisi.',
            'remember_me.boolean' => 'Pilihan ingat saya harus bernilai benar atau salah.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     */
    public function attributes(): array
    {
        return [
            'login' => 'nama pengguna atau email',
            'password' => 'kata sandi',
            'remember_me' => 'ingat saya',
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $normalizedLogin = $this->input('login');

        if (is_string($normalizedLogin)) {
            // Prevent hidden whitespace issues (e.g., mobile keyboard trailing spaces).
            $normalizedLogin = preg_replace('/\s+/', ' ', trim($normalizedLogin));
        }

        // Convert checkbox value to boolean
        $this->merge([
            'login' => $normalizedLogin,
            'remember_me' => $this->has('remember_me') ?
                filter_var($this->remember_me, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false :
                false
        ]);
    }
}
