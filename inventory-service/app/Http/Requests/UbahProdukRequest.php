<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UbahProdukRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'min:1', 'max:255'],
            'variasi' => ['nullable', 'string', 'max:255'],
            'harga' => ['required', 'integer', 'min:0'],
            'sku' => ['prohibited'],
            'stok' => ['prohibited'],
            'aktif' => ['prohibited'],
        ];
    }
}
