import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type BranchSummary = { id: number; name: string; slug: string; city: string };
type DeliveryZoneOption = { id: number; name: string; description: string | null; delivery_fee: string; estimated_minutes: number | null };
type SavedAddress = {
    id: number;
    label: string;
    recipient_name: string;
    phone: string;
    address_line: string;
    landmark: string | null;
    city: string;
    is_default: boolean;
};
type PaymentOption = { value: string; label: string };
type CartSummary = {
    item_count: number;
    subtotal: number;
    items: { id: number; name: string; quantity: number; line_total: number }[];
};

type Props = {
    selectedBranch: BranchSummary;
    cart: CartSummary;
    deliveryZones: DeliveryZoneOption[];
    savedAddresses: SavedAddress[];
    allowedPaymentMethods: {
        delivery: PaymentOption[];
        pickup: PaymentOption[];
    };
};

const formatNgn = (amount: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(amount);

export default function KitchenCheckout({
    selectedBranch,
    cart,
    deliveryZones,
    savedAddresses,
    allowedPaymentMethods,
}: Props) {
    const { auth } = usePage().props;
    const defaultAddress = savedAddresses.find((a) => a.is_default) ?? savedAddresses[0];

    const form = useForm({
        branch_id: selectedBranch.id,
        fulfillment_method: 'delivery' as 'delivery' | 'pickup',
        payment_method: allowedPaymentMethods.delivery[0]?.value ?? 'paystack',
        customer_name: auth.user?.name ?? defaultAddress?.recipient_name ?? '',
        customer_email: auth.user?.email ?? '',
        customer_phone: defaultAddress?.phone ?? '',
        delivery_zone_id: deliveryZones[0]?.id ? String(deliveryZones[0].id) : '',
        customer_address_id: defaultAddress?.id ? String(defaultAddress.id) : '',
        delivery_address: '',
        delivery_landmark: '',
        delivery_instructions: '',
    });

    const currentPaymentOptions =
        form.data.fulfillment_method === 'delivery' ? allowedPaymentMethods.delivery : allowedPaymentMethods.pickup;

    const selectedZone = deliveryZones.find((z) => String(z.id) === form.data.delivery_zone_id);
    const deliveryFee = form.data.fulfillment_method === 'delivery' && selectedZone ? Number(selectedZone.delivery_fee) : 0;
    const grandTotal = cart.subtotal + deliveryFee;

    const handleFulfillmentChange = (method: 'delivery' | 'pickup') => {
        const nextOptions = method === 'delivery' ? allowedPaymentMethods.delivery : allowedPaymentMethods.pickup;
        form.setData((prev) => ({
            ...prev,
            fulfillment_method: method,
            payment_method: nextOptions[0]?.value ?? prev.payment_method,
        }));
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/checkout');
    };

    if (cart.items.length === 0) {
        return (
            <>
                <Head title="Checkout — Lick & Bite Kitchen" />
                <Card className="mx-auto max-w-lg border-[var(--brand-border)] bg-white">
                    <CardHeader>
                        <CardTitle>Your cart is empty</CardTitle>
                        <CardDescription>Add meals from the menu before checking out.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <Button asChild className="bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]">
                            <Link href="/menu">Return to Menu</Link>
                        </Button>
                    </CardContent>
                </Card>
            </>
        );
    }

    return (
        <>
            <Head title="Checkout — Lick & Bite Kitchen" />

            <h1 className="mb-6 text-2xl font-black text-[var(--brand-primary)]">
                Checkout &middot; {selectedBranch.name} Branch
            </h1>

            <form onSubmit={submit} className="grid gap-8 lg:grid-cols-3">
                <div className="space-y-6 lg:col-span-2">
                    <Card className="border-[var(--brand-border)] bg-white">
                        <CardHeader>
                            <CardTitle className="text-base">1. Fulfillment Method</CardTitle>
                        </CardHeader>
                        <CardContent className="flex gap-3">
                            <Button
                                type="button"
                                variant={form.data.fulfillment_method === 'delivery' ? 'default' : 'outline'}
                                className={
                                    form.data.fulfillment_method === 'delivery'
                                        ? 'flex-1 bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]'
                                        : 'flex-1'
                                }
                                onClick={() => handleFulfillmentChange('delivery')}
                            >
                                Delivery
                            </Button>
                            <Button
                                type="button"
                                variant={form.data.fulfillment_method === 'pickup' ? 'default' : 'outline'}
                                className={
                                    form.data.fulfillment_method === 'pickup'
                                        ? 'flex-1 bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]'
                                        : 'flex-1'
                                }
                                onClick={() => handleFulfillmentChange('pickup')}
                            >
                                Branch Pickup ({selectedBranch.name})
                            </Button>
                        </CardContent>
                    </Card>

                    <Card className="border-[var(--brand-border)] bg-white">
                        <CardHeader>
                            <CardTitle className="text-base">2. Customer Details</CardTitle>
                            <CardDescription>
                                {auth.user ? 'Checking out with your account.' : 'Guest checkout enabled — no account required.'}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5 sm:col-span-2">
                                <Label htmlFor="customer_name">Full Name</Label>
                                <Input
                                    id="customer_name"
                                    value={form.data.customer_name}
                                    onChange={(e) => form.setData('customer_name', e.target.value)}
                                    required
                                />
                                <InputError message={form.errors.customer_name} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="customer_email">Email Address</Label>
                                <Input
                                    id="customer_email"
                                    type="email"
                                    value={form.data.customer_email}
                                    onChange={(e) => form.setData('customer_email', e.target.value)}
                                    required
                                />
                                <InputError message={form.errors.customer_email} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="customer_phone">Phone Number</Label>
                                <Input
                                    id="customer_phone"
                                    value={form.data.customer_phone}
                                    onChange={(e) => form.setData('customer_phone', e.target.value)}
                                    required
                                />
                                <InputError message={form.errors.customer_phone} />
                            </div>
                        </CardContent>
                    </Card>

                    {form.data.fulfillment_method === 'delivery' && (
                        <Card className="border-[var(--brand-border)] bg-white">
                            <CardHeader>
                                <CardTitle className="text-base">3. Delivery Zone &amp; Address</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="space-y-1.5">
                                    <Label htmlFor="delivery_zone_id">Delivery Zone ({selectedBranch.name})</Label>
                                    <select
                                        id="delivery_zone_id"
                                        value={form.data.delivery_zone_id}
                                        onChange={(e) => form.setData('delivery_zone_id', e.target.value)}
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                        required
                                    >
                                        <option value="">Select delivery zone</option>
                                        {deliveryZones.map((zone) => (
                                            <option key={zone.id} value={zone.id}>
                                                {zone.name} — {formatNgn(Number(zone.delivery_fee))}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={form.errors.delivery_zone_id} />
                                </div>

                                {savedAddresses.length > 0 && (
                                    <div className="space-y-1.5">
                                        <Label htmlFor="customer_address_id">Saved Address</Label>
                                        <select
                                            id="customer_address_id"
                                            value={form.data.customer_address_id}
                                            onChange={(e) => form.setData('customer_address_id', e.target.value)}
                                            className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                        >
                                            <option value="">Enter a new address below</option>
                                            {savedAddresses.map((addr) => (
                                                <option key={addr.id} value={addr.id}>
                                                    {addr.label}: {addr.address_line} ({addr.city})
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                )}

                                {!form.data.customer_address_id && (
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="space-y-1.5 sm:col-span-2">
                                            <Label htmlFor="delivery_address">Street Address</Label>
                                            <Input
                                                id="delivery_address"
                                                value={form.data.delivery_address}
                                                onChange={(e) => form.setData('delivery_address', e.target.value)}
                                                required
                                            />
                                            <InputError message={form.errors.delivery_address} />
                                        </div>
                                        <div className="space-y-1.5 sm:col-span-2">
                                            <Label htmlFor="delivery_landmark">Nearest Landmark (Optional)</Label>
                                            <Input
                                                id="delivery_landmark"
                                                value={form.data.delivery_landmark}
                                                onChange={(e) => form.setData('delivery_landmark', e.target.value)}
                                            />
                                        </div>
                                    </div>
                                )}

                                <div className="space-y-1.5">
                                    <Label htmlFor="delivery_instructions">Delivery Instructions (Optional)</Label>
                                    <Input
                                        id="delivery_instructions"
                                        value={form.data.delivery_instructions}
                                        onChange={(e) => form.setData('delivery_instructions', e.target.value)}
                                        placeholder="Call upon arrival at gate..."
                                    />
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    <Card className="border-[var(--brand-border)] bg-white">
                        <CardHeader>
                            <CardTitle className="text-base">4. Payment Method</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            {currentPaymentOptions.map((option) => (
                                <label
                                    key={option.value}
                                    className="flex cursor-pointer items-center gap-3 rounded-lg border border-[var(--brand-border)] p-3 text-sm"
                                >
                                    <input
                                        type="radio"
                                        name="payment_method"
                                        value={option.value}
                                        checked={form.data.payment_method === option.value}
                                        onChange={(e) => form.setData('payment_method', e.target.value)}
                                    />
                                    <span className="font-medium">{option.label}</span>
                                </label>
                            ))}
                            <InputError message={form.errors.payment_method} />
                        </CardContent>
                    </Card>
                </div>

                <aside className="lg:col-span-1">
                    <Card className="sticky top-20 border-[var(--brand-border)] bg-white">
                        <CardHeader>
                            <CardTitle className="text-base">Order Summary</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            {cart.items.map((item) => (
                                <div key={item.id} className="flex justify-between">
                                    <span>
                                        {item.quantity} &times; {item.name}
                                    </span>
                                    <span className="font-medium">{formatNgn(item.line_total)}</span>
                                </div>
                            ))}
                            <div className="border-t pt-3">
                                <div className="flex justify-between">
                                    <span>Subtotal</span>
                                    <span>{formatNgn(cart.subtotal)}</span>
                                </div>
                                <div className="mt-1 flex justify-between">
                                    <span>Delivery Fee</span>
                                    <span>{formatNgn(deliveryFee)}</span>
                                </div>
                                <div className="mt-3 flex justify-between text-base font-bold">
                                    <span>Total</span>
                                    <span>{formatNgn(grandTotal)}</span>
                                </div>
                            </div>

                            <Button
                                type="submit"
                                disabled={form.processing}
                                className="mt-4 w-full bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]"
                            >
                                {form.processing ? 'Placing Order...' : `Place Order (${formatNgn(grandTotal)})`}
                            </Button>
                        </CardContent>
                    </Card>
                </aside>
            </form>
        </>
    );
}
