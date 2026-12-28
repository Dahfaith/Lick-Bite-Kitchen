<?php

namespace App\Services\Payments;

use App\Enums\FulfillmentMethod;
use App\Enums\PaymentMethod;
use App\Models\Business;

class PaymentMethodResolver
{
    /**
     * Return payment methods enabled for a specific business and compatible with fulfillment method.
     *
     * @return list<PaymentMethod>
     */
    public function availableFor(Business $business, FulfillmentMethod $fulfillment): array
    {
        $methods = [];

        if ($business->allow_paystack) {
            $methods[] = PaymentMethod::Paystack;
        }

        if ($fulfillment === FulfillmentMethod::Delivery && $business->allow_pay_on_delivery) {
            $methods[] = PaymentMethod::PayOnDelivery;
        }

        if ($fulfillment === FulfillmentMethod::Pickup && $business->allow_pay_on_pickup) {
            $methods[] = PaymentMethod::PayOnPickup;
        }

        return $methods;
    }

    public function isAllowed(Business $business, FulfillmentMethod $fulfillment, PaymentMethod $method): bool
    {
        return in_array($method, $this->availableFor($business, $fulfillment), true);
    }
}
