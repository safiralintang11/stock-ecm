<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StockInRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()->role, \App\Models\User::ROLES, true);
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'exists:products,id'],
            'qty' => ['required', 'integer', 'min:1'],
            'trx_date' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'qty.min' => 'Qty tidak boleh minus.',
            'trx_date.before_or_equal' => 'Tanggal tidak boleh di masa depan.',
        ];
    }
}
