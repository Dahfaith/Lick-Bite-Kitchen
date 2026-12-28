<?php

namespace App\Models;

use App\Enums\DeliveryAssignmentStatus;
use App\Enums\FulfillmentMethod;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $order_number
 * @property int $business_id
 * @property int $branch_id
 * @property int|null $user_id
 * @property string $guest_tracking_token
 * @property string $customer_name
 * @property string $customer_email
 * @property string $customer_phone
 * @property FulfillmentMethod $fulfillment_method
 * @property int|null $delivery_zone_id
 * @property array<string, mixed>|null $delivery_address_snapshot
 * @property string|null $delivery_instructions
 * @property OrderStatus $status
 * @property PaymentMethod $payment_method
 * @property PaymentStatus $payment_status
 * @property string $subtotal
 * @property string $delivery_fee
 * @property string $total
 * @property Carbon $placed_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $completed_at
 * @property Carbon|null $cancelled_at
 * @property string|null $cancellation_reason
 */
class Order extends Model
{
    protected $fillable = [
        'order_number',
        'business_id',
        'branch_id',
        'user_id',
        'guest_tracking_token',
        'customer_name',
        'customer_email',
        'customer_phone',
        'fulfillment_method',
        'delivery_zone_id',
        'delivery_address_snapshot',
        'delivery_instructions',
        'status',
        'payment_method',
        'payment_status',
        'subtotal',
        'delivery_fee',
        'total',
        'placed_at',
        'confirmed_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fulfillment_method' => FulfillmentMethod::class,
            'delivery_address_snapshot' => 'array',
            'status' => OrderStatus::class,
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'subtotal' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total' => 'decimal:2',
            'placed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<DeliveryZone, $this>
     */
    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * @return HasMany<OrderStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<InventoryReservation, $this>
     */
    public function inventoryReservations(): HasMany
    {
        return $this->hasMany(InventoryReservation::class);
    }

    /**
     * @return HasMany<RiderAssignment, $this>
     */
    public function riderAssignments(): HasMany
    {
        return $this->hasMany(RiderAssignment::class)->latest('assigned_at');
    }

    /**
     * @return HasOne<RiderAssignment, $this>
     */
    public function activeRiderAssignment(): HasOne
    {
        return $this->hasOne(RiderAssignment::class)
            ->whereIn('status', DeliveryAssignmentStatus::activeValues())
            ->latestOfMany('assigned_at');
    }
}
