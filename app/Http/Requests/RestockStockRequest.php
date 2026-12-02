<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RestockStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'quantity.required' => 'Jumlah stok masuk wajib diisi.',
            'quantity.integer' => 'Jumlah stok masuk harus berupa angka bulat.',
            'quantity.min' => 'Jumlah stok masuk minimal 1.',
            'quantity.max' => 'Jumlah stok masuk terlalu besar.',
            'note.max' => 'Catatan maksimal 255 karakter.',
        ];
    }
}
