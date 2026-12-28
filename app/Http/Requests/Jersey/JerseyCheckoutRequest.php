<?php

namespace App\Http\Requests\Jersey;

use App\Enums\FulfillmentMethod;
use App\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JerseyCheckoutRequest extends FormRequest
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
        $isDelivery = $this->input('fulfillment_method') === FulfillmentMethod::Delivery->value;
        $hasSavedAddress = ! empty($this->input('customer_address_id'));

        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'fulfillment_method' => ['required', Rule::enum(FulfillmentMethod::class)],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_email' => ['required', 'email', 'max:150'],
            'customer_phone' => ['required', 'string', 'max:32'],
            'delivery_zone_id' => [$isDelivery ? 'required' : 'nullable', 'integer', 'exists:delivery_zones,id'],
            'customer_address_id' => ['nullable', 'integer', 'exists:customer_addresses,id'],
            'delivery_address' => [$isDelivery && ! $hasSavedAddress ? 'required' : 'nullable', 'string', 'max:255'],
            'delivery_landmark' => ['nullable', 'string', 'max:255'],
            'delivery_instructions' => ['nullable', 'string', 'max:500'],
        ];
    }
}
