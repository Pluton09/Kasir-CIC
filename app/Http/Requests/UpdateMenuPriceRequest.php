<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateMenuPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'tenant_price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'price' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ];
    }

    public function messages(): array
    {
        return [
            'tenant_price.integer' => 'Harga tenant harus berupa angka bulat.',
            'tenant_price.min' => 'Harga tenant minimal 0.',
            'tenant_price.max' => 'Harga tenant terlalu besar.',
            'price.integer' => 'Harga kasir harus berupa angka bulat.',
            'price.min' => 'Harga kasir minimal 0.',
            'price.max' => 'Harga kasir terlalu besar.',
        ];
    }

    /**
     * Minimal satu harga harus diisi. Harga kasir boleh kosong karena akan
     * dihitung dari harga tenant dan margin tenant.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $this->filled('tenant_price') && ! $this->filled('price')) {
                $validator->errors()->add('price', 'Isi harga tenant atau harga kasir.');
            }
        });
    }
}
