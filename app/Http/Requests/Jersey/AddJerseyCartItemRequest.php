<?php

namespace App\Http\Requests\Jersey;

use Illuminate\Foundation\Http\FormRequest;

class AddJerseyCartItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'jersey_variation_id' => ['required', 'integer', 'exists:jersey_variations,id'],
            'quantity' => ['sometimes', 'integer', 'min:1', 'max:20'],
        ];
    }
}
