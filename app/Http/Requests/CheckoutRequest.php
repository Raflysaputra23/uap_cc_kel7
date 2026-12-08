<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && ($user->isAdmin() || $user->isKasir());
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('method') && is_string($this->input('method'))) {
            $this->merge([
                'method' => strtolower(trim($this->input('method'))),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', 'string', Rule::in(['cash', 'qris'])],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'method.required' => 'Metode pembayaran wajib dipilih.',
            'method.in' => 'Metode pembayaran harus Tunai atau QRIS.',
            'items.required' => 'Keranjang belanja tidak boleh kosong.',
            'items.array' => 'Format daftar belanja tidak valid.',
            'items.min' => 'Minimal harus ada 1 barang dalam keranjang.',
            'items.*.product_id.required' => 'Produk wajib dipilih.',
            'items.*.product_id.integer' => 'Produk tidak valid.',
            'items.*.quantity.required' => 'Jumlah produk wajib diisi.',
            'items.*.quantity.integer' => 'Jumlah produk harus berupa bilangan bulat.',
            'items.*.quantity.min' => 'Jumlah produk minimal 1.',
            'items.*.quantity.max' => 'Jumlah produk melebihi batas maksimum sistem.',
        ];
    }
}
