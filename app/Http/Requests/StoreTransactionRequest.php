<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTransactionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'in:income,expense,transfer'],
            'amount' => ['required', 'integer', 'min:1'],
            'transaction_date' => ['required', 'date'],
            'money_location_id' => ['required', 'exists:money_locations,id'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'destination_money_location_id' => ['nullable', 'exists:money_locations,id'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'category_id.exists' => 'Kategori tidak valid.',
            'money_location_id.exists' => 'Lokasi uang tidak valid.',
            'destination_money_location_id.exists' => 'Lokasi tujuan tidak valid.',
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'type' => 'jenis transaksi',
            'amount' => 'nominal',
            'transaction_date' => 'tanggal',
            'money_location_id' => 'lokasi uang',
            'category_id' => 'kategori',
            'destination_money_location_id' => 'lokasi tujuan',
            'description' => 'deskripsi',
        ];
    }

    /**
     * Configure validator instance with conditional rules.
     */
    public function withValidator($validator): void
    {
        $validator->sometimes('category_id', 'required', function ($input) {
            return in_array($input->type, ['income', 'expense']);
        });

        $validator->sometimes('destination_money_location_id', 'required', function ($input) {
            return $input->type === 'transfer';
        });

        $validator->sometimes('destination_money_location_id', 'different:money_location_id', function ($input) {
            return $input->type === 'transfer';
        });
    }
}
