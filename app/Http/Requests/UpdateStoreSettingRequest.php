<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStoreSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    protected function prepareForValidation(): void
    {
        $trimmed = [];

        foreach (['store_name', 'address', 'phone', 'receipt_title', 'receipt_footer', 'receipt_paper_size'] as $field) {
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
            'store_name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:30'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['nullable', 'boolean'],
            'qris_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_qris_image' => ['nullable', 'boolean'],
            'receipt_title' => ['required', 'string', 'max:150'],
            'receipt_footer' => ['nullable', 'string', 'max:1000'],
            'show_logo_on_receipt' => ['sometimes', 'boolean'],
            'auto_print_receipt' => ['sometimes', 'boolean'],
            'receipt_paper_size' => ['required', 'in:58mm,80mm'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'store_name.required' => 'Nama toko wajib diisi.',
            'store_name.max' => 'Nama toko maksimal 150 karakter.',
            'address.max' => 'Alamat toko maksimal 500 karakter.',
            'phone.max' => 'Nomor telepon maksimal 30 karakter.',
            'logo.image' => 'Logo toko harus berupa file gambar yang valid.',
            'logo.mimes' => 'Format logo harus JPG, JPEG, PNG, atau WEBP.',
            'logo.max' => 'Ukuran logo maksimal 2 MB.',
            'qris_image.image' => 'Gambar QRIS harus berupa file gambar yang valid.',
            'qris_image.mimes' => 'Format gambar QRIS harus JPG, JPEG, PNG, atau WEBP.',
            'qris_image.max' => 'Ukuran gambar QRIS maksimal 2 MB.',
            'receipt_title.required' => 'Judul struk wajib diisi.',
            'receipt_title.max' => 'Judul struk maksimal 150 karakter.',
            'receipt_footer.max' => 'Ucapan penutup struk maksimal 1000 karakter.',
            'receipt_paper_size.required' => 'Ukuran kertas struk wajib dipilih.',
            'receipt_paper_size.in' => 'Ukuran kertas struk harus 58mm atau 80mm.',
        ];
    }
}
