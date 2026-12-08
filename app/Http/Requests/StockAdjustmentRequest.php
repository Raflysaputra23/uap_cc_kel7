<?php

namespace App\Http\Requests;

class StockAdjustmentRequest extends StockInRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return array_merge($this->baseStockRules(), [
            'actual_stock' => ['required', 'integer', 'min:0', 'max:2147483647'],
            'reason' => ['required', 'string', 'max:100'],
        ]);
    }
}
