<?php

namespace App\Http\Requests;

use App\Models\Sale;
use Illuminate\Foundation\Http\FormRequest;

class CancelSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $sale = $this->route('sale');
        $user = $this->user();

        if (! $sale instanceof Sale || $user === null) {
            return false;
        }

        if ($this->routeIs('transactions.cancel-completed')) {
            return $user->can('cancelCompleted', $sale);
        }

        return $user->can('cancelPending', $sale);
    }

    protected function prepareForValidation(): void
    {
        $rawReason = $this->input('reason');
        if ($rawReason === null && $this->has('cancellation_reason')) {
            $rawReason = $this->input('cancellation_reason');
        }

        if (is_string($rawReason)) {
            $this->merge([
                'reason' => trim($rawReason),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:1', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
            'reason.string' => 'Alasan pembatalan harus berupa teks yang valid.',
            'reason.min' => 'Alasan pembatalan wajib diisi.',
            'reason.max' => 'Alasan pembatalan maksimal 500 karakter.',
        ];
    }
}
