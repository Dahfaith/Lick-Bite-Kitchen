import { Head, usePage } from '@inertiajs/react';
import { CalendarDays, MapPin, UtensilsCrossed } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

export default function KitchenHome() {
    const { brand, auth } = usePage().props;

    return (
        <>
            <Head title="Lick & Bite Kitchen" />

            <section className="rounded-2xl border border-[var(--brand-border)] bg-[var(--brand-accent)] p-8 shadow-sm sm:p-12">
                <div className="flex flex-col items-start gap-6 sm:flex-row sm:items-center sm:justify-between">
                    <div className="max-w-2xl space-y-3">
                        <Badge className="bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]">
                            Restaurant Storefront &middot; Phase 2 Foundation
                        </Badge>
                        <h1 className="text-3xl font-black tracking-tight text-[var(--brand-primary)] sm:text-4xl">
                            {brand.name}
                        </h1>
                        <p className="text-base text-[var(--brand-primary)]/85">
                            {brand.tagline}
                        </p>
                        {auth.user && (
                            <p className="text-sm font-semibold text-[var(--brand-primary)]">
                                Signed in as {auth.user.name} ({auth.user.email})
                            </p>
                        )}
                    </div>

                    <img
                        src="/images/lick-and-bite-logo.jpg"
                        alt="Lick & Bite Kitchen Logo"
                        className="h-28 w-28 rounded-2xl border-4 border-[var(--brand-primary)] object-cover shadow-md"
                    />
                </div>
            </section>

            <section className="mt-8 grid gap-4 sm:grid-cols-3">
                <Card className="border-[var(--brand-border)] bg-white">
                    <CardHeader>
                        <UtensilsCrossed className="mb-1 h-5 w-5 text-[var(--brand-primary)]" />
                        <CardTitle className="text-base text-[var(--brand-primary)]">
                            Shared Menu &amp; Pricing
                        </CardTitle>
                        <CardDescription>
                            Global menu across Osogbo &amp; Ilesha with per-branch availability overrides.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground">
                        Scheduled for Phase 4 implementation.
                    </CardContent>
                </Card>

                <Card className="border-[var(--brand-border)] bg-white">
                    <CardHeader>
                        <CalendarDays className="mb-1 h-5 w-5 text-[var(--brand-primary)]" />
                        <CardTitle className="text-base text-[var(--brand-primary)]">
                            Dine-In Reservations
                        </CardTitle>
                        <CardDescription>
                            Branch-configured operating hours, time slots, and guest capacity validation.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground">
                        Scheduled for Phase 4 implementation.
                    </CardContent>
                </Card>

                <Card className="border-[var(--brand-border)] bg-white">
                    <CardHeader>
                        <MapPin className="mb-1 h-5 w-5 text-[var(--brand-primary)]" />
                        <CardTitle className="text-base text-[var(--brand-primary)]">
                            Delivery &amp; Live Tracking
                        </CardTitle>
                        <CardDescription>
                            Predefined branch zones, Paystack checkout, and Leaflet live rider tracking.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground">
                        Scheduled for Phase 6 implementation.
                    </CardContent>
                </Card>
            </section>
        </>
    );
}
