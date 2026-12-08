<?php

namespace App\Http\Requests;

use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePendingSaleItemsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $sale = $this->route('sale');

        if (! $sale instanceof Sale || $this->user() === null) {
            return false;
        }

        return $this->user()->can('updatePendingItems', $sale);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer', 'min:1', 'max:2147483647', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:2147483647'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Minimal 1 barang harus tetap aktif. Gunakan tombol Batalkan jika semua barang batal dibeli.',
            'items.array' => 'Format penyesuaian daftar barang tidak valid.',
            'items.min' => 'Minimal 1 barang harus tetap aktif. Gunakan tombol Batalkan jika semua barang batal dibeli.',
            'items.*.sale_item_id.required' => 'ID item transaksi wajib diisi.',
            'items.*.sale_item_id.integer' => 'ID item transaksi tidak valid.',
            'items.*.sale_item_id.min' => 'ID item transaksi tidak valid.',
            'items.*.sale_item_id.max' => 'ID item transaksi tidak valid.',
            'items.*.sale_item_id.distinct' => 'Terdapat item duplikat pada penyesuaian transaksi.',
            'items.*.quantity.required' => 'Jumlah barang wajib diisi.',
            'items.*.quantity.integer' => 'Jumlah barang harus berupa bilangan bulat.',
            'items.*.quantity.min' => 'Jumlah barang minimal 1.',
            'items.*.quantity.max' => 'Jumlah barang melebihi batas maksimum sistem.',
        ];
    }
}
