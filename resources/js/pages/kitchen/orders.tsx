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
    status: string;
    status_label: string;
    payment_method: string;
    payment_status: string;
    payment_status_label: string;
    total: number;
    items_count: number;
    placed_at: string;
};

const formatNgn = (amount: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(amount);

export default function KitchenOrders({ orders }: { orders: OrderSummary[] }) {
    return (
        <>
            <Head title="My Orders — Lick & Bite Kitchen" />

            <div className="space-y-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-black text-[var(--brand-primary)]">My Orders</h1>
                        <p className="text-sm text-[var(--brand-primary)]/75">
                            Your Lick &amp; Bite Kitchen order history.
                        </p>
                    </div>
                    <Button asChild className="bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]">
                        <Link href="/menu">New Order</Link>
                    </Button>
                </div>

                {orders.length === 0 ? (
                    <Card className="border-[var(--brand-border)] bg-white">
                        <CardContent className="py-10 text-center text-sm text-muted-foreground">
                            You haven&apos;t placed any Lick &amp; Bite Kitchen orders yet.
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-4">
                        {orders.map((order) => (
                            <Card key={order.id} className="border-[var(--brand-border)] bg-white">
                                <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
                                    <div>
                                        <CardTitle className="text-base">{order.order_number}</CardTitle>
                                        <CardDescription>
                                            {order.branch} &middot; {order.fulfillment_method} &middot; {order.items_count}{' '}
                                            item(s) &middot; {new Date(order.placed_at).toLocaleDateString()}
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
