<?php

namespace App\Services\Customer;

use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CustomerAddressService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(User $user, array $attributes): CustomerAddress
    {
        return DB::transaction(function () use ($user, $attributes): CustomerAddress {
            $hasExistingAddresses = $user->addresses()->lockForUpdate()->exists();
            $shouldBeDefault = (bool) ($attributes['is_default'] ?? false) || ! $hasExistingAddresses;

            if ($shouldBeDefault) {
                $user->addresses()
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            /** @var CustomerAddress $address */
            $address = $user->addresses()->create([
                ...$attributes,
                'is_default' => $shouldBeDefault,
            ]);

            return $address->fresh(['branch']) ?? $address;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(CustomerAddress $address, array $attributes): CustomerAddress
    {
        return DB::transaction(function () use ($address, $attributes): CustomerAddress {
            $shouldBeDefault = array_key_exists('is_default', $attributes)
                ? (bool) $attributes['is_default']
                : (bool) $address->is_default;

            if ($shouldBeDefault) {
                CustomerAddress::query()
                    ->where('user_id', $address->user_id)
                    ->where('id', '!=', $address->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            $address->update([
                ...$attributes,
                'is_default' => $shouldBeDefault,
            ]);

            return $address->fresh(['branch']) ?? $address;
        });
    }

    public function setDefault(CustomerAddress $address): CustomerAddress
    {
        return DB::transaction(function () use ($address): CustomerAddress {
            CustomerAddress::query()
                ->where('user_id', $address->user_id)
                ->where('id', '!=', $address->id)
                ->where('is_default', true)
                ->update(['is_default' => false]);

            $address->update(['is_default' => true]);

            return $address->fresh(['branch']) ?? $address;
        });
    }

    public function delete(CustomerAddress $address): void
    {
        DB::transaction(function () use ($address): void {
            $userId = $address->user_id;
            $wasDefault = (bool) $address->is_default;

            $address->delete();

            if ($wasDefault) {
                $replacement = CustomerAddress::query()
                    ->where('user_id', $userId)
                    ->latest('id')
                    ->first();

                if ($replacement !== null) {
                    $replacement->update(['is_default' => true]);
                }
            }
        });
    }
}
