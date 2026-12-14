<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array(
            $this->user()?->role,
            ['kasir'],
            true
        );
    }

    public function rules(): array
    {
        return [
            'operation_id' => ['required', 'uuid'],
            'channel' => ['sometimes', 'required', 'in:web,shopee,tiktok'],
            'channel_reference' => ['nullable', 'required_if:channel,shopee,tiktok', 'string', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]{2,63}$/'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['required', 'array:sku,jumlah'],
            'items.*.sku' => [
                'required',
                'string',
                'regex:/^[A-Z]{3}-[0-9]{3}$/',
                'distinct',
            ],
            'items.*.jumlah' => [
                'required',
                'integer',
                'min:1',
                'max:1000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Keranjang masih kosong.',
            'items.min' => 'Pilih minimal satu produk.',
            'items.max' => 'Maksimal 50 jenis produk per transaksi.',
            'items.*.sku.distinct' => 'Produk yang sama tidak boleh berulang. Gabungkan jumlahnya.',
            'items.*.jumlah.min' => 'Jumlah produk minimal 1.',
            'items.*.jumlah.max' => 'Jumlah produk maksimal 1000.',
        ];
    }
}
