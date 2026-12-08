<?php

namespace App\Http\Requests;

class StockOutRequest extends StockInRequest
{
    /**
     * @var list<string>
     */
    public const QUICK_REASONS = [
        'rusak',
        'hilang',
        'kedaluwarsa',
        'kebutuhan internal',
        'lainnya',
    ];

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_merge($this->baseStockRules(), [
            'quantity' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'reason' => ['required', 'string', 'max:100'],
        ]);
    }
}
