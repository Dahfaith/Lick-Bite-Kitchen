import { Head, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type OrderSummary = {
    id: number;
    order_number: string;
    tracking_token: string;
    branch: string | null;
    fulfillment_method: string;
    status_label: string;
    payment_status_label: string;
    total: number;
    items_count: number;
    placed_at: string;
};

const formatNgn = (amount: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(amount);

export default function JerseyOrders({ orders }: { orders: OrderSummary[] }) {
    return (
        <>
            <Head title="My Jersey Orders — PITCH & THREAD" />

            <div className="space-y-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-black uppercase">My Jersey Orders</h1>
                        <p className="text-sm text-slate-600">Your PITCH &amp; THREAD order history.</p>
                    </div>
                    <Button asChild className="bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]">
                        <Link href="/shop">Shop Jerseys</Link>
                    </Button>
                </div>

                {orders.length === 0 ? (
                    <Card className="bg-white">
                        <CardContent className="py-10 text-center text-sm text-muted-foreground">
                            You haven&apos;t placed any PITCH &amp; THREAD orders yet.
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-4">
                        {orders.map((order) => (
                            <Card key={order.id} className="bg-white">
                                <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                                    <div>
                                        <CardTitle className="text-base">{order.order_number}</CardTitle>
                                        <CardDescription>
                                            {order.branch} &middot; {order.fulfillment_method} &middot;{' '}
                                            {order.items_count} item(s) &middot;{' '}
                                            {new Date(order.placed_at).toLocaleDateString()}
                                        </CardDescription>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Badge>{order.status_label}</Badge>
                                        <Badge variant="outline">{order.payment_status_label}</Badge>
                                    </div>
                                </CardHeader>
                                <CardContent className="flex items-center justify-between pt-2">
                                    <span className="font-bold">{formatNgn(order.total)}</span>
                                    <Button asChild size="sm" variant="outline">
                                        <Link href={`/orders/track/${order.tracking_token}`}>Track Order</Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}
