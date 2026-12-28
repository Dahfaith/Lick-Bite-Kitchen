import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { AlertTriangle, Bike, Clock, MapPin, Phone, Radio, ShieldOff } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

export type TrackingSnapshot = {
    is_delivery: boolean;
    tracking_active: boolean;
    gps_state: 'live' | 'stale' | 'unavailable' | 'awaiting_pickup' | 'unassigned' | 'stopped' | 'not_applicable';
    stale_threshold_seconds: number;
    last_updated_at: string | null;
    age_seconds: number | null;
    rider: {
        name: string;
        vehicle_type: string;
        phone: string;
    } | null;
    assignment_status: string | null;
    assignment_status_label: string | null;
    location: {
        latitude: number;
        longitude: number;
        accuracy_meters: number | null;
        heading: number | null;
    } | null;
};

type LiveRiderMapProps = {
    trackingToken: string;
    initialTracking: TrackingSnapshot;
};

const riderPinIcon = L.divIcon({
    className: 'rider-map-pin',
    html: `<div style="width:28px;height:28px;border-radius:9999px;background:#10b981;border:3px solid #ffffff;box-shadow:0 2px 8px rgba(0,0,0,0.35);display:flex;align-items:center;justify-content:center;color:#052e16;font-weight:800;font-size:12px;">R</div>`,
    iconSize: [28, 28],
    iconAnchor: [14, 14],
});

const stalePinIcon = L.divIcon({
    className: 'rider-map-pin-stale',
    html: `<div style="width:28px;height:28px;border-radius:9999px;background:#f59e0b;border:3px solid #ffffff;box-shadow:0 2px 8px rgba(0,0,0,0.35);display:flex;align-items:center;justify-content:center;color:#451a03;font-weight:800;font-size:12px;">?</div>`,
    iconSize: [28, 28],
    iconAnchor: [14, 14],
});

export function LiveRiderMap({ trackingToken, initialTracking }: LiveRiderMapProps) {
    const [tracking, setTracking] = useState<TrackingSnapshot>(initialTracking);
    const [pollError, setPollError] = useState<string | null>(null);
    const mapContainerRef = useRef<HTMLDivElement | null>(null);
    const mapInstanceRef = useRef<L.Map | null>(null);
    const markerRef = useRef<L.Marker | null>(null);

    // Poll tracking endpoint every 12 seconds while delivery is not stopped/finished.
    useEffect(() => {
        if (!tracking.is_delivery || tracking.gps_state === 'stopped' || tracking.gps_state === 'not_applicable') {
            return;
        }

        let cancelled = false;

        const poll = async () => {
            try {
                const res = await fetch(`/orders/track/${encodeURIComponent(trackingToken)}/tracking`, {
                    headers: { Accept: 'application/json' },
                });

                if (!res.ok) {
                    return;
                }

                const data = (await res.json()) as { tracking?: TrackingSnapshot };
                if (!cancelled && data.tracking) {
                    setTracking(data.tracking);
                    setPollError(null);
                }
            } catch {
                if (!cancelled) {
                    setPollError('Network connection interrupted while refreshing rider location.');
                }
            }
        };

        const intervalId = window.setInterval(poll, 12000);

        return () => {
            cancelled = true;
            window.clearInterval(intervalId);
        };
    }, [trackingToken, tracking.is_delivery, tracking.gps_state]);

    // Initialize and update Leaflet OpenStreetMap when coordinates are available.
    useEffect(() => {
        const container = mapContainerRef.current;

        if (!container || !tracking.tracking_active || !tracking.location) {
            if (mapInstanceRef.current) {
                mapInstanceRef.current.remove();
                mapInstanceRef.current = null;
                markerRef.current = null;
            }

            return;
        }

        const { latitude, longitude } = tracking.location;
        const icon = tracking.gps_state === 'live' ? riderPinIcon : stalePinIcon;

        if (!mapInstanceRef.current) {
            const map = L.map(container, {
                center: [latitude, longitude],
                zoom: 15,
                scrollWheelZoom: false,
            });

            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors',
            }).addTo(map);

            markerRef.current = L.marker([latitude, longitude], { icon }).addTo(map);
            mapInstanceRef.current = map;
        } else {
            mapInstanceRef.current.setView([latitude, longitude], mapInstanceRef.current.getZoom());
            if (markerRef.current) {
                markerRef.current.setLatLng([latitude, longitude]);
                markerRef.current.setIcon(icon);
            } else {
                markerRef.current = L.marker([latitude, longitude], { icon }).addTo(mapInstanceRef.current);
            }
        }
    }, [tracking.tracking_active, tracking.gps_state, tracking.location]);

    useEffect(() => {
        return () => {
            if (mapInstanceRef.current) {
                mapInstanceRef.current.remove();
                mapInstanceRef.current = null;
                markerRef.current = null;
            }
        };
    }, []);

    if (!tracking.is_delivery || tracking.gps_state === 'not_applicable') {
        return null;
    }

    const formattedUpdatedAt = tracking.last_updated_at
        ? new Date(tracking.last_updated_at).toLocaleTimeString([], {
              hour: '2-digit',
              minute: '2-digit',
              second: '2-digit',
          })
        : null;

    return (
        <Card className="overflow-hidden border bg-white">
            <CardHeader className="pb-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <CardTitle className="flex items-center gap-2 text-base">
                        <Bike className="h-4 w-4" />
                        Live Delivery Tracking
                    </CardTitle>

                    {tracking.gps_state === 'live' && (
                        <Badge className="bg-emerald-600 text-white">
                            <Radio className="mr-1 h-3 w-3 animate-pulse" />
                            Live GPS
                        </Badge>
                    )}
                    {tracking.gps_state === 'stale' && (
                        <Badge variant="outline" className="border-amber-500 bg-amber-50 text-amber-800">
                            <AlertTriangle className="mr-1 h-3 w-3" />
                            Location Stale
                        </Badge>
                    )}
                    {tracking.gps_state === 'unavailable' && (
                        <Badge variant="secondary">Location Unavailable</Badge>
                    )}
                    {tracking.gps_state === 'awaiting_pickup' && (
                        <Badge variant="outline">Rider Assigned — Awaiting Pickup</Badge>
                    )}
                    {tracking.gps_state === 'unassigned' && (
                        <Badge variant="outline">Awaiting Rider Assignment</Badge>
                    )}
                    {tracking.gps_state === 'stopped' && (
                        <Badge variant="secondary">
                            <ShieldOff className="mr-1 h-3 w-3" />
                            Tracking Stopped
                        </Badge>
                    )}
                </div>

                {tracking.rider && (
                    <CardDescription className="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <span>
                            Rider: <strong className="text-foreground">{tracking.rider.name}</strong> ({tracking.rider.vehicle_type})
                            {tracking.assignment_status_label ? ` · ${tracking.assignment_status_label}` : ''}
                        </span>
                        {tracking.rider.phone && tracking.gps_state !== 'stopped' && (
                            <a
                                href={`tel:${tracking.rider.phone}`}
                                className="inline-flex items-center gap-1 font-medium text-emerald-700 hover:underline"
                            >
                                <Phone className="h-3.5 w-3.5" />
                                {tracking.rider.phone}
                            </a>
                        )}
                    </CardDescription>
                )}
            </CardHeader>

            <CardContent className="space-y-3">
                {tracking.gps_state === 'stopped' && (
                    <p className="rounded-md bg-slate-50 p-3 text-sm text-slate-600">
                        Live rider tracking has stopped because this delivery has been completed or cancelled.
                    </p>
                )}

                {tracking.gps_state === 'unassigned' && (
                    <p className="rounded-md bg-slate-50 p-3 text-sm text-slate-600">
                        Your order is being prepared. A branch dispatch rider will be assigned shortly.
                    </p>
                )}

                {tracking.gps_state === 'awaiting_pickup' && (
                    <p className="rounded-md bg-slate-50 p-3 text-sm text-slate-600">
                        Your rider has been assigned. Live location sharing begins once the rider picks up your order from the branch.
                    </p>
                )}

                {tracking.gps_state === 'unavailable' && (
                    <div className="rounded-md border border-slate-200 bg-slate-50 p-3 text-sm text-slate-700">
                        <p className="font-medium">Rider GPS signal is currently unavailable.</p>
                        <p className="mt-1 text-xs text-slate-500">
                            No recent coordinates have been received from the rider&apos;s device. We will display the map automatically as soon as a GPS update arrives.
                        </p>
                    </div>
                )}

                {tracking.gps_state === 'stale' && (
                    <div className="rounded-md border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                        <strong>Last known position (stale):</strong> No new GPS update has been received in the last{' '}
                        {tracking.age_seconds ?? tracking.stale_threshold_seconds} seconds. The pin below shows the rider&apos;s last reported location and is not currently live.
                    </div>
                )}

                {tracking.tracking_active && tracking.location && (
                    <div className="space-y-2">
                        <div
                            ref={mapContainerRef}
                            className="z-0 h-64 w-full overflow-hidden rounded-lg border"
                            aria-label="Live rider location map"
                        />
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                            <span className="inline-flex items-center gap-1">
                                <Clock className="h-3.5 w-3.5" />
                                Last updated: {formattedUpdatedAt ?? 'Unknown'}
                                {tracking.age_seconds !== null ? ` (${tracking.age_seconds}s ago)` : ''}
                            </span>
                            <span className="inline-flex items-center gap-1">
                                <MapPin className="h-3.5 w-3.5" />
                                {tracking.location.latitude.toFixed(5)}, {tracking.location.longitude.toFixed(5)}
                            </span>
                        </div>
                    </div>
                )}

                {pollError && <p className="text-xs text-amber-700">{pollError}</p>}
            </CardContent>
        </Card>
    );
}
