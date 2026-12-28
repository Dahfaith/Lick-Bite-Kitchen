<?php

namespace App\Services\Payments;

use App\Enums\BusinessCode;
use App\Enums\InventoryReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Services\Jersey\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class PaystackService
{
    public function __construct(private readonly InventoryService $inventoryService) {}

    /**
     * Initialize a Paystack transaction server-side using database-computed order totals.
     *
     * @return array{payment: Payment, authorization_url: string, reference: string}
     */
    public function initialize(Order $order, string $callbackUrl): array
    {
        $secretKey = (string) config('services.paystack.secret_key');
        $baseUrl = rtrim((string) config('services.paystack.base_url', 'https://api.paystack.co'), '/');

        if ($secretKey === '') {
            throw new RuntimeException('Paystack secret key is not configured.');
        }

        $reference = 'PSK-'.strtoupper(Str::random(16));
        $amountKobo = (int) round(((float) $order->total) * 100);

        $payment = Payment::query()->create([
            'order_id' => $order->id,
            'provider' => 'paystack',
            'reference' => $reference,
            'amount' => $order->total,
            'currency' => 'NGN',
            'status' => PaymentStatus::Pending,
        ]);

        $response = Http::withToken($secretKey)
            ->acceptJson()
            ->timeout(20)
            ->post("{$baseUrl}/transaction/initialize", [
                'email' => $order->customer_email,
                'amount' => $amountKobo,
                'currency' => 'NGN',
                'reference' => $reference,
                'callback_url' => $callbackUrl,
                'metadata' => [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'business_id' => $order->business_id,
                    'branch_id' => $order->branch_id,
                ],
            ]);

        $body = $response->json();

        if (! $response->successful() || empty($body['status']) || empty($body['data']['authorization_url'])) {
            $payment->update([
                'status' => PaymentStatus::Failed,
                'gateway_response' => is_array($body) ? $body : ['raw' => $response->body()],
            ]);

            throw new RuntimeException((string) ($body['message'] ?? 'Unable to initialize Paystack payment.'));
        }

        $payment->update([
            'gateway_response' => $body,
        ]);

        return [
            'payment' => $payment,
            'authorization_url' => (string) $body['data']['authorization_url'],
            'reference' => $reference,
        ];
    }

    /**
     * Verify a Paystack transaction reference strictly server-side.
     */
    public function verify(string $reference): Payment
    {
        $secretKey = (string) config('services.paystack.secret_key');
        $baseUrl = rtrim((string) config('services.paystack.base_url', 'https://api.paystack.co'), '/');

        if ($secretKey === '') {
            throw new RuntimeException('Paystack secret key is not configured.');
        }

        $payment = Payment::query()->where('reference', $reference)->firstOrFail();

        if ($payment->status === PaymentStatus::Paid) {
            return $payment;
        }

        $response = Http::withToken($secretKey)
            ->acceptJson()
            ->timeout(20)
            ->get("{$baseUrl}/transaction/verify/{$reference}");

        $body = $response->json();

        if (! $response->successful() || empty($body['status']) || ! is_array($body['data'] ?? null)) {
            throw new RuntimeException('Unable to verify Paystack transaction.');
        }

        $data = $body['data'];

        return $this->settleVerifiedTransaction($reference, $data, isWebhook: false);
    }

    /**
     * Validate Paystack HMAC-SHA512 webhook signature against raw request payload.
     */
    public function verifyWebhookSignature(string $rawPayload, ?string $signature): bool
    {
        $secretKey = (string) config('services.paystack.secret_key');

        if ($secretKey === '' || $signature === null || $signature === '') {
            return false;
        }

        $computed = hash_hmac('sha512', $rawPayload, $secretKey);

        return hash_equals($computed, $signature);
    }

    /**
     * Handle verified Paystack webhook payload idempotently.
     *
     * @param  array<string, mixed>  $payload
     */
    public function handleWebhook(array $payload): ?Payment
    {
        $event = (string) ($payload['event'] ?? '');
        $data = $payload['data'] ?? null;

        if ($event !== 'charge.success' || ! is_array($data) || empty($data['reference'])) {
            return null;
        }

        return $this->settleVerifiedTransaction((string) $data['reference'], $data, isWebhook: true);
    }

    /**
     * Idempotently settle a verified Paystack payment using PostgreSQL row locking
     * and canonical PaymentStatus::Paid. Handles both restaurant orders and jersey
     * inventory conversion / late-payment requires_attention workflow.
     *
     * @param  array<string, mixed>  $gatewayData
     */
    protected function settleVerifiedTransaction(string $reference, array $gatewayData, bool $isWebhook): Payment
    {
        $attentionOrder = null;
        $attentionReason = null;

        $settled = DB::transaction(function () use ($reference, $gatewayData, $isWebhook, &$attentionOrder, &$attentionReason): Payment {
            /** @var Payment $payment */
            $payment = Payment::query()
                ->where('reference', $reference)
                ->lockForUpdate()
                ->firstOrFail();

            // Idempotency guard: never double-process an already paid transaction
            if ($payment->status === PaymentStatus::Paid) {
                if ($isWebhook && $payment->webhook_received_at === null) {
                    $payment->update(['webhook_received_at' => now()]);
                }

                return $payment;
            }

            $gatewayStatus = (string) ($gatewayData['status'] ?? '');
            $paidKobo = (int) ($gatewayData['amount'] ?? 0);
            $expectedKobo = (int) round(((float) $payment->amount) * 100);
            $currency = strtoupper((string) ($gatewayData['currency'] ?? ''));

            if ($gatewayStatus !== 'success' || $paidKobo !== $expectedKobo || $currency !== strtoupper($payment->currency)) {
                $payment->update([
                    'status' => PaymentStatus::Failed,
                    'gateway_response' => $gatewayData,
                    'webhook_received_at' => $isWebhook ? now() : $payment->webhook_received_at,
                ]);

                /** @var Order $failedOrder */
                $failedOrder = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
                $failedOrder->update(['payment_status' => PaymentStatus::Failed]);

                $this->inventoryService->releaseReservations(
                    $failedOrder,
                    InventoryReservationStatus::Released,
                    null,
                    'Released reservation due to failed/mismatched Paystack payment.',
                );

                return $payment->fresh() ?? $payment;
            }

            // Verified payment: always record canonical PaymentStatus::Paid
            $payment->update([
                'status' => PaymentStatus::Paid,
                'provider_reference' => isset($gatewayData['id']) ? (string) $gatewayData['id'] : $payment->provider_reference,
                'gateway_response' => $gatewayData,
                'verified_at' => now(),
                'webhook_received_at' => $isWebhook ? now() : $payment->webhook_received_at,
            ]);

            /** @var Order $order */
            $order = Order::query()->with('business')->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $fromStatus = $order->status;

            if ($order->business?->code === BusinessCode::PitchAndThread) {
                $converted = $this->inventoryService->convertReservationsToSale(
                    $order,
                    null,
                    'Paystack payment verified and stock deducted.',
                );

                if ($converted) {
                    $order->update([
                        'payment_status' => PaymentStatus::Paid,
                        'status' => OrderStatus::Confirmed,
                        'confirmed_at' => now(),
                    ]);

                    OrderStatusHistory::query()->create([
                        'order_id' => $order->id,
                        'from_status' => $fromStatus,
                        'to_status' => OrderStatus::Confirmed,
                        'changed_by_user_id' => null,
                        'notes' => 'Paystack payment verified; reserved jersey stock deducted.',
                        'created_at' => now(),
                    ]);
                } elseif ($this->inventoryService->attemptLatePaymentFulfillment($order)) {
                    $order->update([
                        'payment_status' => PaymentStatus::Paid,
                        'status' => OrderStatus::Confirmed,
                        'confirmed_at' => now(),
                        'cancelled_at' => null,
                        'cancellation_reason' => null,
                    ]);

                    OrderStatusHistory::query()->create([
                        'order_id' => $order->id,
                        'from_status' => $fromStatus,
                        'to_status' => OrderStatus::Confirmed,
                        'changed_by_user_id' => null,
                        'notes' => 'Late Paystack payment verified after hold expiry; fulfilled from available stock.',
                        'created_at' => now(),
                    ]);
                } else {
                    $attentionReason = 'Paystack confirmed payment after the 15-minute stock reservation expired and requested stock is no longer available at this branch.';

                    $order->update([
                        'payment_status' => PaymentStatus::Paid,
                        'status' => OrderStatus::RequiresAttention,
                        'cancelled_at' => null,
                    ]);

                    OrderStatusHistory::query()->create([
                        'order_id' => $order->id,
                        'from_status' => $fromStatus,
                        'to_status' => OrderStatus::RequiresAttention,
                        'changed_by_user_id' => null,
                        'notes' => $attentionReason,
                        'created_at' => now(),
                    ]);

                    $attentionOrder = $order->fresh();
                }

                return $payment->fresh(['order']) ?? $payment;
            }

            // Lick & Bite Kitchen order settlement
            $orderUpdates = [
                'payment_status' => PaymentStatus::Paid,
            ];

            if ($order->status === OrderStatus::Pending) {
                $orderUpdates['status'] = OrderStatus::Confirmed;
                $orderUpdates['confirmed_at'] = now();
            }

            $order->update($orderUpdates);

            if ($fromStatus === OrderStatus::Pending) {
                OrderStatusHistory::query()->create([
                    'order_id' => $order->id,
                    'from_status' => $fromStatus,
                    'to_status' => OrderStatus::Confirmed,
                    'changed_by_user_id' => null,
                    'notes' => 'Payment verified via Paystack.',
                    'created_at' => now(),
                ]);
            }

            return $payment->fresh(['order']) ?? $payment;
        });

        if ($attentionOrder instanceof Order && is_string($attentionReason)) {
            $this->inventoryService->notifyAdminsOfAttentionOrder($attentionOrder, $attentionReason);
        }

        return $settled;
    }
}
