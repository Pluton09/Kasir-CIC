<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OpnameStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'note' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'stock.required' => 'Jumlah stok baru wajib diisi.',
            'stock.integer' => 'Jumlah stok baru harus berupa angka bulat.',
            'stock.min' => 'Jumlah stok baru tidak boleh negatif.',
            'stock.max' => 'Jumlah stok baru terlalu besar.',
            'note.required' => 'Catatan opname wajib diisi.',
            'note.string' => 'Catatan opname harus berupa teks.',
            'note.max' => 'Catatan opname maksimal 255 karakter.',
        ];
    }
}
