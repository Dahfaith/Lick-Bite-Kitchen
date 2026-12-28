<?php

namespace App\Http\Controllers\Jersey;

use App\Enums\BusinessCode;
use App\Enums\FulfillmentMethod;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Jersey\JerseyCheckoutRequest;
use App\Models\Branch;
use App\Models\Business;
use App\Models\DeliveryZone;
use App\Services\Jersey\JerseyOrderService;
use App\Services\Orders\CartService;
use App\Services\Payments\PaymentMethodResolver;
use App\Services\Payments\PaystackService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly CartService $cartService,
        private readonly PaymentMethodResolver $paymentMethodResolver,
        private readonly JerseyOrderService $orderService,
        private readonly PaystackService $paystackService,
    ) {}

    public function show(Request $request): Response
    {
        $business = Business::query()->where('code', BusinessCode::PitchAndThread->value)->firstOrFail();
        $branches = $business->branches()
            ->where('branches.is_active', true)
            ->wherePivot('is_active', true)
            ->orderBy('branches.name')
            ->get();

        $branchId = $request->query('branch', $request->session()->get('jersey_branch_id'));
        $branch = $branches->first(fn (Branch $b): bool => (string) $b->id === (string) $branchId || $b->slug === (string) $branchId)
            ?? $branches->firstOrFail();

        $request->session()->put('jersey_branch_id', $branch->id);

        $cart = $this->cartService->resolve($business, $branch, $request->user(), $this->cartService->sessionCartToken($request), createIfMissing: false);

        $deliveryZones = DeliveryZone::query()
            ->where('branch_id', $branch->id)
            ->where('is_active', true)
            ->orderBy('delivery_fee')
            ->get(['id', 'name', 'description', 'delivery_fee', 'estimated_minutes']);

        $savedAddresses = $request->user()
            ? $request->user()->addresses()
                ->orderByDesc('is_default')
                ->latest('id')
                ->get(['id', 'branch_id', 'label', 'recipient_name', 'phone', 'address_line', 'landmark', 'city', 'state', 'is_default'])
            : [];

        return Inertia::render('jersey/checkout', [
            'selectedBranch' => $branch->only(['id', 'name', 'slug', 'city']),
            'cart' => $this->cartService->jerseySummary($cart, $branch),
            'deliveryZones' => $deliveryZones,
            'savedAddresses' => $savedAddresses,
            'reservationTtlMinutes' => (int) config('platform.paystack_reservation_ttl_minutes', 15),
            'allowedPaymentMethods' => [
                'delivery' => array_map(
                    fn (PaymentMethod $m): array => ['value' => $m->value, 'label' => $m->label()],
                    $this->paymentMethodResolver->availableFor($business, FulfillmentMethod::Delivery),
                ),
                'pickup' => array_map(
                    fn (PaymentMethod $m): array => ['value' => $m->value, 'label' => $m->label()],
                    $this->paymentMethodResolver->availableFor($business, FulfillmentMethod::Pickup),
                ),
            ],
        ]);
    }

    public function store(JerseyCheckoutRequest $request): SymfonyResponse
    {
        $business = Business::query()->where('code', BusinessCode::PitchAndThread->value)->firstOrFail();
        $branch = Branch::query()->whereKey($request->integer('branch_id'))->where('is_active', true)->firstOrFail();

        $cart = $this->cartService->resolve($business, $branch, $request->user(), $this->cartService->sessionCartToken($request), createIfMissing: false);

        if ($cart === null) {
            return back()->withErrors(['cart' => 'Your jersey bag is empty.']);
        }

        $order = $this->orderService->createFromCart($business, $branch, $cart, $request->validated(), $request->user());

        if ($order->payment_method === PaymentMethod::Paystack) {
            try {
                $callbackUrl = route('jersey.payment.callback', ['token' => $order->guest_tracking_token]);
                $init = $this->paystackService->initialize($order, $callbackUrl);

                return Inertia::location($init['authorization_url']);
            } catch (Throwable $e) {
                return redirect()
                    ->route('jersey.orders.track', ['token' => $order->guest_tracking_token])
                    ->with('error', 'Order created and stock reserved, but Paystack initialization failed: '.$e->getMessage());
            }
        }

        return redirect()
            ->route('jersey.orders.track', ['token' => $order->guest_tracking_token])
            ->with('status', "Order {$order->order_number} placed and stock reserved pending staff confirmation.");
    }

    public function paystackCallback(Request $request, string $token): RedirectResponse
    {
        $reference = (string) $request->query('reference', $request->query('trxref', ''));

        if ($reference === '') {
            return redirect()
                ->route('jersey.orders.track', ['token' => $token])
                ->with('error', 'Missing payment reference.');
        }

        try {
            $payment = $this->paystackService->verify($reference);

            return redirect()
                ->route('jersey.orders.track', ['token' => $token])
                ->with('status', $payment->status->value === 'paid'
                    ? 'Payment verified successfully!'
                    : 'Payment verification did not succeed.');
        } catch (Throwable $e) {
            return redirect()
                ->route('jersey.orders.track', ['token' => $token])
                ->with('error', 'Unable to verify payment right now: '.$e->getMessage());
        }
    }
}
