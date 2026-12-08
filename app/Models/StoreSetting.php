<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class StoreSetting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_name',
        'address',
        'phone',
        'logo',
        'qris_image',
        'receipt_title',
        'receipt_footer',
        'show_logo_on_receipt',
        'auto_print_receipt',
        'receipt_paper_size',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'show_logo_on_receipt' => 'boolean',
            'auto_print_receipt' => 'boolean',
        ];
    }

    /**
     * Ambil pengaturan toko atau buat bawaan.
     */
    public static function current(): self
    {
        return static::query()->orderBy('id')->first()
            ?? static::query()->firstOrCreate(
                ['store_name' => 'SK4MART'],
                [
                    'receipt_title' => 'SK4MART - BUSINESS CENTER',
                    'receipt_footer' => 'Terima kasih telah berbelanja di SK4MART.',
                    'show_logo_on_receipt' => true,
                    'auto_print_receipt' => true,
                    'receipt_paper_size' => '58mm',
                ]
            );
    }

    public function logoUrl(): ?string
    {
        if (! $this->logo) {
            return null;
        }

        return Storage::disk('public')->url($this->logo);
    }

    public function qrisImageUrl(): ?string
    {
        if (! $this->qris_image) {
            return null;
        }

        return Storage::disk('public')->url($this->qris_image);
    }
}
