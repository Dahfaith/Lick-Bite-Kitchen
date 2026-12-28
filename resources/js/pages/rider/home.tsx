import { Head, Link, router } from '@inertiajs/react';
import { Bike, CheckCircle2, ChevronRight, MapPin, Package, XCircle } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type RiderProfile = {
    id: number;
    name: string;
    phone: string;
    vehicle_type: string;
    plate_number: string | null;
    is_available: boolean;
    branch: { id: number; name: string; city: string; phone: string | null } | null;
    business: { id: number; name: string; code: string } | null;
};

type AssignmentSummary = {
    id: number;
    status: string;
    status_label: string;
    can_share_gps: boolean;
    assigned_at: string;
    order_number: string;
    business_name: string;
    business_code: string;
    branch_name: string;
    customer_name: string;
    delivery_zone: string | null;
    address_line: string | null;
    city: string | null;
    payment_method: string;
    payment_status: string;
    total: number;
};

type HistoryItem = {
    id: number;
    status: string;
    status_label: string;
    order_number: string;
    business_name: string;
    branch_name: string;
    customer_name: string;
    failure_reason: string | null;
    completed_at: string | null;
};

const formatNgn = (amount: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(amount);

export default function RiderHome({
    rider,
    stats,
    activeAssignments,
    recentHistory,
}: {
    rider: RiderProfile;
    stats: { active: number; delivered: number; failed: number };
    activeAssignments: AssignmentSummary[];
    recentHistory: HistoryItem[];
}) {
    const toggleAvailability = () => {
        router.patch('/rider/availability', {}, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Dispatch Rider Portal" />

            <div className="space-y-5">
                {/* Rider Status Card */}
                <Card className="border-slate-800 bg-slate-900 text-slate-100">
                    <CardHeader className="pb-3">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <CardTitle className="text-lg">{rider.name}</CardTitle>
                                <CardDescription className="text-slate-400">
                                    {rider.branch?.name} Branch &middot; {rider.vehicle_type}
                                    {rider.plate_number ? ` (${rider.plate_number})` : ''}
                                </CardDescription>
                                <p className="mt-1 text-xs text-slate-400">
                                    Scope: {rider.business ? rider.business.name : 'Shared (Kitchen & Jerseys)'}
                                </p>
                            </div>
                            <Badge className={rider.is_available ? 'bg-emerald-500 text-slate-950' : 'bg-slate-700 text-slate-200'}>
                                {rider.is_available ? 'Available' : 'Offline'}
                            </Badge>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        <Button
                            onClick={toggleAvailability}
                            variant={rider.is_available ? 'outline' : 'default'}
                            className={
                                rider.is_available
                                    ? 'w-full border-slate-700 bg-slate-800 text-slate-100 hover:bg-slate-700'
                                    : 'w-full bg-emerald-500 font-semibold text-slate-950 hover:bg-emerald-400'
                            }
                        >
                            {rider.is_available ? 'Go Offline / Pause Assignments' : 'Go Available for Dispatch'}
                        </Button>

                        <div className="grid grid-cols-3 gap-2 pt-1 text-center">
                            <div className="rounded-lg bg-slate-950/70 p-2.5">
                                <p className="text-xl font-bold text-emerald-400">{stats.active}</p>
                                <p className="text-[11px] text-slate-400">Active</p>
                            </div>
                            <div className="rounded-lg bg-slate-950/70 p-2.5">
                                <p className="text-xl font-bold text-slate-100">{stats.delivered}</p>
                                <p className="text-[11px] text-slate-400">Delivered</p>
                            </div>
                            <div className="rounded-lg bg-slate-950/70 p-2.5">
                                <p className="text-xl font-bold text-amber-400">{stats.failed}</p>
                                <p className="text-[11px] text-slate-400">Failed</p>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {/* Active Assignments */}
                <div className="space-y-3">
                    <h2 className="flex items-center gap-2 text-sm font-semibold tracking-wide text-slate-300 uppercase">
                        <Bike className="h-4 w-4 text-emerald-400" />
                        Assigned Deliveries ({activeAssignments.length})
                    </h2>

                    {activeAssignments.length === 0 ? (
                        <Card className="border-slate-800 bg-slate-900/60 text-slate-300">
                            <CardContent className="py-8 text-center text-sm text-slate-400">
                                No active deliveries assigned right now.
                            </CardContent>
                        </Card>
                    ) : (
                        activeAssignments.map((item) => (
                            <Link key={item.id} href={`/rider/deliveries/${item.id}`} className="block">
                                <Card className="border-slate-800 bg-slate-900 text-slate-100 transition hover:border-emerald-500/60">
                                    <CardContent className="p-4">
                                        <div className="flex items-start justify-between gap-2">
                                            <div>
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <span className="font-mono text-sm font-bold">{item.order_number}</span>
                                                    <Badge variant="outline" className="border-slate-700 text-[11px] text-slate-300">
                                                        {item.business_name}
                                                    </Badge>
                                                </div>
                                                <p className="mt-1 text-sm font-medium">{item.customer_name}</p>
                                            </div>
                                            <Badge className="bg-emerald-500/20 text-emerald-300">
                                                {item.status_label}
                                            </Badge>
                                        </div>

                                        <div className="mt-3 flex items-center justify-between text-xs text-slate-400">
                                            <span className="flex items-center gap-1 truncate">
                                                <MapPin className="h-3.5 w-3.5 shrink-0 text-emerald-400" />
                                                {item.delivery_zone || item.address_line || item.branch_name}
                                            </span>
                                            <span className="flex items-center gap-1 font-semibold text-slate-200">
                                                {item.payment_status === 'paid' ? 'Paid' : `Collect ${formatNgn(item.total)}`}
                                                <ChevronRight className="h-4 w-4" />
                                            </span>
                                        </div>
                                    </CardContent>
                                </Card>
                            </Link>
                        ))
                    )}
                </div>

                {/* Recent History */}
                {recentHistory.length > 0 && (
                    <div className="space-y-2.5">
                        <h2 className="flex items-center gap-2 text-sm font-semibold tracking-wide text-slate-400 uppercase">
                            <Package className="h-4 w-4" />
                            Recent History
                        </h2>
                        <div className="space-y-2">
                            {recentHistory.map((h) => (
                                <div
                                    key={h.id}
                                    className="flex items-center justify-between rounded-lg border border-slate-800 bg-slate-900/50 px-3.5 py-2.5 text-xs"
                                >
                                    <div>
                                        <p className="font-semibold text-slate-200">
                                            {h.order_number} &middot; {h.customer_name}
                                        </p>
                                        <p className="text-slate-400">{h.business_name}</p>
                                        {h.failure_reason && (
                                            <p className="mt-0.5 text-amber-400">Reason: {h.failure_reason}</p>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-1 text-right">
                                        {h.status === 'delivered' ? (
                                            <CheckCircle2 className="h-4 w-4 text-emerald-400" />
                                        ) : (
                                            <XCircle className="h-4 w-4 text-amber-400" />
                                        )}
                                        <span className="text-slate-300">{h.status_label}</span>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}
