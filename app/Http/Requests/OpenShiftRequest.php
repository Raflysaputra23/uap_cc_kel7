<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OpenShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isAdmin() || $user->isKasir());
    }

    protected function prepareForValidation(): void
    {
        $trimmed = [];

        foreach (['opening_cash', 'notes'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed[$field] = trim($this->input($field));
            }
        }

        if ($trimmed !== []) {
            $this->merge($trimmed);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'opening_cash' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'opening_cash.required' => 'Modal awal kas wajib diisi.',
            'opening_cash.numeric' => 'Modal awal kas harus berupa angka yang valid.',
            'opening_cash.min' => 'Modal awal kas minimal Rp 0.',
            'opening_cash.max' => 'Modal awal kas melebihi batas maksimum sistem.',
            'notes.max' => 'Catatan pembukaan shift maksimal 1000 karakter.',
        ];
    }
}
