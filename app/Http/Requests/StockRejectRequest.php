<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StockRejectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()->role, \App\Models\User::ROLES, true);
    }

    public function rules(): array
    {
        return [
            'product_id' => ['required', 'exists:products,id'],
            'from_location' => ['required', 'in:main,display'],
            'qty' => ['required', 'integer', 'min:1'],
            'reject_date' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'qty.min' => 'Qty tidak boleh kurang dari 1.',
            'reject_date.before_or_equal' => 'Tanggal tidak boleh di masa depan.',
        ];
    }
}