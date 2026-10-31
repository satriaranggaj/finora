<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'required', 'in:income,expense,transfer'],
            'amount' => ['sometimes', 'required', 'integer', 'min:1'],
            'transaction_date' => ['sometimes', 'required', 'date'],
            'money_location_id' => ['sometimes', 'required', 'exists:money_locations,id'],
            'category_id' => ['sometimes', 'nullable', 'exists:categories,id'],
            'destination_money_location_id' => ['sometimes', 'nullable', 'exists:money_locations,id'],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }
}
