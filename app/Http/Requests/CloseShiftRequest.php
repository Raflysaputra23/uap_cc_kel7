<?php

namespace App\Http\Requests;

use App\Models\CashShift;
use Illuminate\Foundation\Http\FormRequest;

class CloseShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        $cashShift = $this->route('cashShift');

        if (! $cashShift instanceof CashShift || $this->user() === null) {
            return false;
        }

        return $this->user()->can('close', $cashShift);
    }

    protected function prepareForValidation(): void
    {
        $trimmed = [];

        foreach (['closing_cash', 'notes'] as $field) {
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
            'closing_cash' => ['required', 'numeric', 'min:0', 'max:9999999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'cancel_pending' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'closing_cash.required' => 'Kas fisik akhir wajib diisi.',
            'closing_cash.numeric' => 'Kas fisik akhir harus berupa angka yang valid.',
            'closing_cash.min' => 'Kas fisik akhir tidak boleh bernilai negatif.',
            'closing_cash.max' => 'Kas fisik akhir melebihi batas maksimum sistem.',
            'notes.max' => 'Catatan penutupan shift maksimal 1000 karakter.',
        ];
    }
}
