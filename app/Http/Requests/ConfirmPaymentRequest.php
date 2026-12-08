<?php

namespace App\Http\Requests;

use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfirmPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $sale = $this->route('sale');

        if (! $sale instanceof Sale || $this->user() === null) {
            return false;
        }

        return $this->user()->can('confirmPayment', $sale);
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        if ($this->has('method') && is_string($this->input('method'))) {
            $merged['method'] = strtolower(trim($this->input('method')));
        }

        $effectiveMethod = $merged['method'] ?? $this->input('method');
        if ($effectiveMethod === 'qris') {
            $merged['amount_paid'] = null;
        } elseif ($this->has('amount_paid') && is_string($this->input('amount_paid'))) {
            $trimmedAmount = trim($this->input('amount_paid'));
            $merged['amount_paid'] = $trimmedAmount === '' ? null : $trimmedAmount;
        }

        if ($effectiveMethod === 'cash') {
            $merged['reference_number'] = null;
        } elseif ($this->has('reference_number') && is_string($this->input('reference_number'))) {
            $trimmedRef = trim($this->input('reference_number'));
            $merged['reference_number'] = $trimmedRef === '' ? null : $trimmedRef;
        }

        if ($merged !== []) {
            $this->merge($merged);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', 'string', Rule::in(['cash', 'qris'])],
            'amount_paid' => [
                'exclude_unless:method,cash',
                'required',
                'nullable',
                'numeric',
                'min:0',
                'max:9999999999.99',
            ],
            'reference_number' => ['exclude_unless:method,qris', 'nullable', 'string', 'max:100'],
            'items' => ['sometimes', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required_with:items', 'integer', 'min:1', 'max:2147483647', 'distinct'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1', 'max:2147483647'],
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
            'amount_paid.required' => 'Nominal uang tunai diterima wajib diisi.',
            'amount_paid.numeric' => 'Nominal uang tunai harus berupa angka yang valid.',
            'amount_paid.min' => 'Nominal uang tunai tidak boleh bernilai negatif.',
            'amount_paid.max' => 'Nominal uang tunai melebihi batas maksimum sistem.',
            'reference_number.max' => 'Nomor referensi QRIS maksimal 100 karakter.',
            'items.array' => 'Format penyesuaian daftar barang tidak valid.',
            'items.min' => 'Minimal 1 barang harus tetap aktif. Gunakan tombol Batalkan jika semua barang batal dibeli.',
            'items.*.sale_item_id.required_with' => 'ID item transaksi wajib diisi.',
            'items.*.sale_item_id.integer' => 'ID item transaksi tidak valid.',
            'items.*.sale_item_id.min' => 'ID item transaksi tidak valid.',
            'items.*.sale_item_id.max' => 'ID item transaksi tidak valid.',
            'items.*.sale_item_id.distinct' => 'Terdapat item duplikat pada penyesuaian transaksi.',
            'items.*.quantity.required_with' => 'Jumlah barang wajib diisi.',
            'items.*.quantity.integer' => 'Jumlah barang harus berupa bilangan bulat.',
            'items.*.quantity.min' => 'Jumlah barang minimal 1.',
            'items.*.quantity.max' => 'Jumlah barang melebihi batas maksimum sistem.',
        ];
    }
}
