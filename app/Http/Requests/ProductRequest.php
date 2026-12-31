<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if ($this->has('price')) {
            $updates['price'] = $this->normalizePrice($this->input('price'));
        }

        if (is_array($this->input('product_prices'))) {
            $updates['product_prices'] = array_map(function ($item) {
                if (is_array($item) && array_key_exists('price', $item)) {
                    $item['price'] = $this->normalizePrice($item['price']);
                }

                return $item;
            }, $this->input('product_prices'));
        }

        if (!empty($updates)) {
            $this->merge($updates);
        }
    }

    private function normalizePrice($value)
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return null;
            }
            // Strip a leading currency symbol only when followed by a number (e.g. "$1500")
            if (preg_match('/^\$\s*(\d+(?:\.\d+)?)$/', $trimmed, $matches)) {
                return $matches[1];
            }

            return $trimmed;
        }

        return $value;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'description' => 'max:510',
            'disabled' => 'boolean',
            'name' => 'required|max:255',
            'price' => 'nullable|numeric|min:0|max:9999999999.99',
            'rubro.id' => 'required_without:subrubro.id|exists:rubros,id',
            'subrubro.id' => 'sometimes|required|exists:subrubros,id',
            'subrubro' => 'required_without:subrubro.id',

            'product_prices' => 'nullable|array',
            'product_prices.*.name' => 'nullable|max:255',
            'product_prices.*.price' => 'nullable|numeric|min:0|max:9999999999.99',

            'product_hashtags' => 'nullable|array',
            'product_hashtags.*.name' => 'sometimes|required_without:product_hashtags.*.deleted_at|max:255',
            'product_hashtags.*.to' => 'nullable|max:255',
        ];
    }
}
