<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property string $provider
 * @property string $reference
 * @property string|null $provider_reference
 * @property string $amount
 * @property string $currency
 * @property PaymentStatus $status
 * @property array<string, mixed>|null $gateway_response
 * @property Carbon|null $verified_at
 * @property Carbon|null $webhook_received_at
 */
class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'provider',
        'reference',
        'provider_reference',
        'amount',
        'currency',
        'status',
        'gateway_response',
        'verified_at',
        'webhook_received_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'status' => PaymentStatus::class,
            'gateway_response' => 'array',
            'verified_at' => 'datetime',
            'webhook_received_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
