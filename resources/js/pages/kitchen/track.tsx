import { Head, Link } from '@inertiajs/react';
import { CheckCircle2, Clock, MapPin, Receipt } from 'lucide-react';
import { LiveRiderMap, type TrackingSnapshot } from '@/components/shared/live-rider-map';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type TrackedOrder = {
    order_number: string;
    tracking_token: string;
    branch: { name: string; city: string; phone: string | null } | null;
    customer_name: string;
    customer_phone: string;
    fulfillment_label: string;
    delivery_zone: { name: string; estimated_minutes: number | null } | null;
    delivery_address: { address_line?: string; landmark?: string | null; city?: string } | null;
    delivery_instructions: string | null;
    status: string;
    status_label: string;
    payment_method: string;
    payment_status: string;
    payment_status_label: string;
    subtotal: number;
    delivery_fee: number;
    total: number;
    placed_at: string;
    items: { id: number; name: string; quantity: number; unit_price: number; line_total: number }[];
    history: { status: string; label: string; notes: string | null; created_at: string }[];
};

const formatNgn = (amount: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(amount);

export default function KitchenTrack({
    order,
    tracking,
}: {
    order: TrackedOrder;
    tracking: TrackingSnapshot;
}) {
    return (
        <>
            <Head title={`Order ${order.order_number} — Lick & Bite Kitchen`} />

            <div className="mx-auto max-w-3xl space-y-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-black text-[var(--brand-primary)]">
                            Order {order.order_number}
                        </h1>
                        <p className="text-sm text-[var(--brand-primary)]/75">
                            {order.branch?.name} Branch &middot; {order.fulfillment_label}
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Badge className="bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]">
                            {order.status_label}
                        </Badge>
                        <Badge variant={order.payment_status === 'paid' ? 'default' : 'outline'}>
                            {order.payment_status_label}
                        </Badge>
                    </div>
                </div>

                <LiveRiderMap trackingToken={order.tracking_token} initialTracking={tracking} />

                <Card className="border-[var(--brand-border)] bg-white">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Clock className="h-4 w-4" />
                            Order Timeline
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {order.history.map((entry, idx) => (
                            <div key={`${entry.status}-${idx}`} className="flex items-start gap-3 text-sm">
                                <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600" />
                                <div>
                                    <p className="font-semibold">{entry.label}</p>
                                    {entry.notes && <p className="text-xs text-muted-foreground">{entry.notes}</p>}
                                    <p className="text-xs text-muted-foreground">
                                        {new Date(entry.created_at).toLocaleString()}
                                    </p>
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <div className="grid gap-6 sm:grid-cols-2">
                    <Card className="border-[var(--brand-border)] bg-white">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Receipt className="h-4 w-4" />
                                Items Ordered
                            </CardTitle>
                            <CardDescription>Payment: {order.payment_method}</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2 text-sm">
                            {order.items.map((item) => (
                                <div key={item.id} className="flex justify-between">
                                    <span>
                                        {item.quantity} &times; {item.name}
                                    </span>
                                    <span className="font-medium">{formatNgn(item.line_total)}</span>
                                </div>
                            ))}
                            <div className="mt-3 space-y-1 border-t pt-3">
                                <div className="flex justify-between text-xs text-muted-foreground">
                                    <span>Subtotal</span>
                                    <span>{formatNgn(order.subtotal)}</span>
                                </div>
                                <div className="flex justify-between text-xs text-muted-foreground">
                                    <span>Delivery Fee</span>
                                    <span>{formatNgn(order.delivery_fee)}</span>
                                </div>
                                <div className="flex justify-between pt-1 text-base font-bold">
                                    <span>Total</span>
                                    <span>{formatNgn(order.total)}</span>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="border-[var(--brand-border)] bg-white">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <MapPin className="h-4 w-4" />
                                Customer &amp; Fulfillment
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2 text-sm">
                            <p className="font-medium">{order.customer_name}</p>
                            <p className="text-muted-foreground">{order.customer_phone}</p>
                            {order.delivery_zone && (
                                <p className="text-muted-foreground">Zone: {order.delivery_zone.name}</p>
                            )}
                            {order.delivery_address?.address_line && (
                                <p className="text-muted-foreground">
                                    {order.delivery_address.address_line}
                                    {order.delivery_address.landmark ? ` (${order.delivery_address.landmark})` : ''}
                                </p>
                            )}
                            {order.delivery_instructions && (
                                <p className="text-xs text-muted-foreground">
                                    Instructions: {order.delivery_instructions}
                                </p>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <div>
                    <Button asChild variant="outline">
                        <Link href="/menu">Order More Food</Link>
                    </Button>
                </div>
            </div>
        </>
    );
}
