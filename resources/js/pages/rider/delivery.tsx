import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    CheckCircle2,
    MapPin,
    Navigation,
    Package,
    Phone,
    Radio,
    WifiOff,
} from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

type DeliveryAssignmentDetail = {
    id: number;
    status: string;
    status_label: string;
    can_share_gps: boolean;
    allowed_next_statuses: { value: string; label: string }[];
    failure_reason: string | null;
    notes: string | null;
    gps: {
        state: string;
        stale_threshold_seconds: number;
        last_updated_at: string | null;
        latitude: number | null;
        longitude: number | null;
    };
};

type DeliveryOrderDetail = {
    order_number: string;
    business_name: string;
    branch: { name: string; city: string; phone: string | null } | null;
    customer_name: string;
    customer_phone: string | null;
    delivery_zone: { name: string; estimated_minutes: number | null } | null;
    delivery_address: {
        address_line_1?: string;
        address_line?: string;
        landmark?: string | null;
        city?: string;
    } | null;
    delivery_instructions: string | null;
    payment_method: string;
    payment_status: string;
    payment_status_label: string;
    total: number;
    items: { id: number; name: string; quantity: number }[];
};

const formatNgn = (amount: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(amount);

function getCsrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export default function RiderDelivery({
    assignment,
    order,
}: {
    assignment: DeliveryAssignmentDetail;
    order: DeliveryOrderDetail | null;
}) {
    const [showFailureForm, setShowFailureForm] = useState(false);
    const [failureReason, setFailureReason] = useState('');
    const [submitting, setSubmitting] = useState(false);

    // Browser GPS sharing state
    const [gpsSharing, setGpsSharing] = useState(false);
    const [gpsNotice, setGpsNotice] = useState<string | null>(null);
    const [lastSentAt, setLastSentAt] = useState<string | null>(assignment.gps.last_updated_at);
    const [isOnline, setIsOnline] = useState<boolean>(typeof navigator !== 'undefined' ? navigator.onLine : true);
    const [tabHiddenWarning, setTabHiddenWarning] = useState(false);

    const watchIdRef = useRef<number | null>(null);
    const lastSentEpochRef = useRef<number>(0);

    const sendCoords = useCallback(
        async (position: GeolocationPosition) => {
            const now = Date.now();
            // Throttle network writes to at most once every 10 seconds
            if (now - lastSentEpochRef.current < 10000) {
                return;
            }
            lastSentEpochRef.current = now;

            if (!navigator.onLine) {
                setGpsNotice('Device is offline. GPS updates will resume when connectivity returns.');
                return;
            }

            try {
                const res = await fetch(`/rider/deliveries/${assignment.id}/location`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-XSRF-TOKEN': getCsrfToken(),
                    },
                    body: JSON.stringify({
                        latitude: position.coords.latitude,
                        longitude: position.coords.longitude,
                        accuracy_meters: position.coords.accuracy ?? null,
                        heading: position.coords.heading ?? null,
                    }),
                });

                if (res.ok) {
                    const data = (await res.json()) as { recorded_at?: string };
                    setLastSentAt(data.recorded_at ?? new Date().toISOString());
                    setGpsNotice(null);
                } else {
                    setGpsNotice('Could not save location update right now.');
                }
            } catch {
                setGpsNotice('Network error while sending GPS update.');
            }
        },
        [assignment.id],
    );

    const stopGps = useCallback(() => {
        if (watchIdRef.current !== null && 'geolocation' in navigator) {
            navigator.geolocation.clearWatch(watchIdRef.current);
            watchIdRef.current = null;
        }
        setGpsSharing(false);
    }, []);

    const startGps = useCallback(() => {
        if (!assignment.can_share_gps) {
            setGpsNotice('GPS sharing is only active after pickup and while out for delivery.');
            return;
        }

        if (!('geolocation' in navigator)) {
            setGpsNotice('This browser does not support GPS location sharing.');
            return;
        }

        setGpsNotice('Requesting device GPS permission...');
        setGpsSharing(true);

        watchIdRef.current = navigator.geolocation.watchPosition(
            (pos) => {
                void sendCoords(pos);
            },
            (err) => {
                if (err.code === err.PERMISSION_DENIED) {
                    setGpsNotice('Location permission was denied. Enable GPS permission in your browser settings to share live location.');
                    stopGps();
                } else if (err.code === err.POSITION_UNAVAILABLE) {
                    setGpsNotice('GPS signal unavailable. Please ensure device location services are turned on.');
                } else if (err.code === err.TIMEOUT) {
                    setGpsNotice('GPS timed out waiting for a fix. Retrying automatically...');
                } else {
                    setGpsNotice('Unable to read GPS location.');
                }
            },
            {
                enableHighAccuracy: true,
                maximumAge: 10000,
                timeout: 15000,
            },
        );
    }, [assignment.can_share_gps, sendCoords, stopGps]);

    // Stop GPS automatically if assignment moves out of active tracking states or unmounts
    useEffect(() => {
        if (!assignment.can_share_gps) {
            stopGps();
        }
        return () => stopGps();
    }, [assignment.can_share_gps, stopGps]);

    // Monitor network connectivity and tab visibility
    useEffect(() => {
        const onOnline = () => setIsOnline(true);
        const onOffline = () => setIsOnline(false);
        const onVisibility = () => {
            if (document.visibilityState === 'hidden' && gpsSharing) {
                setTabHiddenWarning(true);
            }
        };

        window.addEventListener('online', onOnline);
        window.addEventListener('offline', onOffline);
        document.addEventListener('visibilitychange', onVisibility);

        return () => {
            window.removeEventListener('online', onOnline);
            window.removeEventListener('offline', onOffline);
            document.removeEventListener('visibilitychange', onVisibility);
        };
    }, [gpsSharing]);

    const handleTransition = (nextStatus: string) => {
        if (nextStatus === 'failed') {
            setShowFailureForm(true);
            return;
        }

        setSubmitting(true);
        router.patch(
            `/rider/deliveries/${assignment.id}/status`,
            { status: nextStatus },
            {
                preserveScroll: true,
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const submitFailure = () => {
        if (!failureReason.trim()) {
            return;
        }
        setSubmitting(true);
        router.patch(
            `/rider/deliveries/${assignment.id}/status`,
            {
                status: 'failed',
                failure_reason: failureReason.trim(),
            },
            {
                preserveScroll: true,
                onFinish: () => {
                    setSubmitting(false);
                    setShowFailureForm(false);
                },
            },
        );
    };

    const addressLine = order?.delivery_address?.address_line_1 || order?.delivery_address?.address_line;

    return (
        <>
            <Head title={`Delivery ${order?.order_number ?? ''}`} />

            <div className="space-y-4">
                <Link
                    href="/rider"
                    className="inline-flex items-center gap-1.5 text-xs font-medium text-slate-400 hover:text-slate-100"
                >
                    <ArrowLeft className="h-3.5 w-3.5" />
                    Back to Assigned Deliveries
                </Link>

                {/* Header Card */}
                <Card className="border-slate-800 bg-slate-900 text-slate-100">
                    <CardHeader className="pb-3">
                        <div className="flex items-start justify-between gap-2">
                            <div>
                                <p className="text-xs font-semibold text-emerald-400 uppercase">
                                    {order?.business_name}
                                </p>
                                <CardTitle className="mt-0.5 font-mono text-lg">
                                    {order?.order_number}
                                </CardTitle>
                                <CardDescription className="text-slate-400">
                                    Branch: {order?.branch?.name}
                                </CardDescription>
                            </div>
                            <Badge className="bg-emerald-500 text-slate-950">{assignment.status_label}</Badge>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-3 text-sm">
                        {order && (
                            <div
                                className={
                                    order.payment_status === 'paid'
                                        ? 'rounded-lg bg-emerald-950/60 px-3 py-2 text-emerald-300'
                                        : 'rounded-lg bg-amber-950/70 px-3 py-2 text-amber-300'
                                }
                            >
                                {order.payment_status === 'paid' ? (
                                    <span className="font-semibold">
                                        PAID ONLINE ({order.payment_method}) — Do not collect cash
                                    </span>
                                ) : (
                                    <span className="font-semibold">
                                        COLLECT ON DELIVERY: {formatNgn(order.total)} ({order.payment_method})
                                    </span>
                                )}
                            </div>
                        )}

                        <div className="space-y-1.5 rounded-lg bg-slate-950/70 p-3">
                            <p className="font-semibold text-slate-100">{order?.customer_name}</p>
                            {order?.delivery_zone && (
                                <p className="text-xs text-slate-400">Zone: {order.delivery_zone.name}</p>
                            )}
                            {addressLine && (
                                <p className="flex items-start gap-1.5 text-xs text-slate-300">
                                    <MapPin className="mt-0.5 h-3.5 w-3.5 shrink-0 text-emerald-400" />
                                    <span>
                                        {addressLine}
                                        {order?.delivery_address?.landmark ? ` (${order.delivery_address.landmark})` : ''}
                                    </span>
                                </p>
                            )}
                            {order?.delivery_instructions && (
                                <p className="text-xs text-amber-300">
                                    Note: {order.delivery_instructions}
                                </p>
                            )}
                            {order?.customer_phone && (
                                <a
                                    href={`tel:${order.customer_phone}`}
                                    className="mt-2 inline-flex w-full items-center justify-center gap-2 rounded-md bg-slate-800 px-3 py-2 text-xs font-semibold text-emerald-300 hover:bg-slate-700"
                                >
                                    <Phone className="h-3.5 w-3.5" />
                                    Call Customer ({order.customer_phone})
                                </a>
                            )}
                        </div>
                    </CardContent>
                </Card>

                {/* Live Browser GPS Sharing Card */}
                {assignment.can_share_gps && (
                    <Card className="border-slate-800 bg-slate-900 text-slate-100">
                        <CardHeader className="pb-2">
                            <div className="flex items-center justify-between gap-2">
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Navigation className="h-4 w-4 text-emerald-400" />
                                    Live GPS Sharing
                                </CardTitle>
                                <Badge className={gpsSharing ? 'bg-emerald-500 text-slate-950' : 'bg-slate-700 text-slate-200'}>
                                    {gpsSharing ? (
                                        <span className="inline-flex items-center gap-1">
                                            <Radio className="h-3 w-3 animate-pulse" /> Sharing
                                        </span>
                                    ) : (
                                        'Paused'
                                    )}
                                </Badge>
                            </div>
                            <CardDescription className="text-xs text-slate-400">
                                Keep this browser tab open while delivering. Mobile browsers pause GPS if the screen is locked or tab is backgrounded.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {!isOnline && (
                                <div className="flex items-center gap-2 rounded-md bg-amber-950/70 p-2.5 text-xs text-amber-300">
                                    <WifiOff className="h-4 w-4 shrink-0" />
                                    You are offline. Location updates cannot be sent until your connection returns.
                                </div>
                            )}

                            {tabHiddenWarning && (
                                <div className="flex items-center gap-2 rounded-md bg-amber-950/70 p-2.5 text-xs text-amber-300">
                                    <AlertTriangle className="h-4 w-4 shrink-0" />
                                    This tab was in the background — GPS updates may have paused while inactive.
                                </div>
                            )}

                            {gpsNotice && (
                                <p className="rounded-md bg-slate-950 p-2.5 text-xs text-amber-300">{gpsNotice}</p>
                            )}

                            {lastSentAt && (
                                <p className="text-xs text-slate-400">
                                    Last GPS update sent: {new Date(lastSentAt).toLocaleTimeString()}
                                </p>
                            )}

                            <Button
                                onClick={gpsSharing ? stopGps : startGps}
                                className={
                                    gpsSharing
                                        ? 'w-full bg-slate-800 text-slate-100 hover:bg-slate-700'
                                        : 'w-full bg-emerald-500 font-semibold text-slate-950 hover:bg-emerald-400'
                                }
                            >
                                {gpsSharing ? 'Pause GPS Sharing' : 'Start Live GPS Sharing'}
                            </Button>
                        </CardContent>
                    </Card>
                )}

                {/* Status Action Buttons */}
                {assignment.allowed_next_statuses.length > 0 && (
                    <Card className="border-slate-800 bg-slate-900 text-slate-100">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-base">Update Delivery Status</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2.5">
                            {assignment.allowed_next_statuses.map((next) => (
                                <Button
                                    key={next.value}
                                    disabled={submitting}
                                    onClick={() => handleTransition(next.value)}
                                    variant={next.value === 'failed' ? 'destructive' : 'default'}
                                    className={
                                        next.value === 'failed'
                                            ? 'w-full'
                                            : 'w-full bg-emerald-500 font-semibold text-slate-950 hover:bg-emerald-400'
                                    }
                                >
                                    {next.value === 'delivered' && <CheckCircle2 className="mr-1.5 h-4 w-4" />}
                                    {next.value === 'accepted' && 'Accept Assignment'}
                                    {next.value === 'picked_up' && 'Confirm Pickup from Branch'}
                                    {next.value === 'in_transit' && 'Start Delivery (Out for Delivery)'}
                                    {next.value === 'delivered' && 'Mark Delivery Completed'}
                                    {next.value === 'failed' && 'Report Failed Delivery Attempt'}
                                </Button>
                            ))}

                            {showFailureForm && (
                                <div className="mt-3 space-y-2 rounded-lg border border-amber-500/40 bg-slate-950 p-3">
                                    <label className="block text-xs font-medium text-amber-300">
                                        Reason for failed delivery attempt (required)
                                    </label>
                                    <textarea
                                        value={failureReason}
                                        onChange={(e) => setFailureReason(e.target.value)}
                                        placeholder="e.g. Customer unreachable after 3 calls, wrong address..."
                                        className="w-full rounded-md border border-slate-700 bg-slate-900 px-3 py-2 text-sm text-slate-100 placeholder:text-slate-500 focus:border-emerald-500 focus:outline-none"
                                        rows={3}
                                    />
                                    <div className="flex gap-2">
                                        <Button
                                            size="sm"
                                            variant="destructive"
                                            disabled={submitting || !failureReason.trim()}
                                            onClick={submitFailure}
                                        >
                                            Submit Failed Attempt
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => setShowFailureForm(false)}
                                        >
                                            Cancel
                                        </Button>
                                    </div>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* Items List */}
                {order && order.items.length > 0 && (
                    <Card className="border-slate-800 bg-slate-900 text-slate-100">
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-sm text-slate-300">
                                <Package className="h-4 w-4" />
                                Items ({order.items.length})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-1.5 text-xs text-slate-300">
                            {order.items.map((item) => (
                                <div key={item.id} className="flex justify-between">
                                    <span>
                                        {item.quantity} &times; {item.name}
                                    </span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}
            </div>
        </>
    );
}
