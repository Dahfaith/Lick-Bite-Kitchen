import { Head, usePage } from '@inertiajs/react';
import { PackageCheck, ShieldCheck, Store } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

export default function JerseyHome() {
    const { brand, auth } = usePage().props;

    return (
        <>
            <Head title="PITCH & THREAD — Football Jerseys" />

            <section className="rounded-2xl border border-slate-800 bg-[var(--brand-primary)] p-8 text-[var(--brand-primary-foreground)] shadow-sm sm:p-12">
                <div className="max-w-2xl space-y-3">
                    <Badge className="bg-[var(--brand-accent)] font-semibold text-[var(--brand-accent-foreground)]">
                        Subdomain Storefront &middot; Phase 2 Foundation
                    </Badge>
                    <h1 className="text-3xl font-black tracking-tight uppercase sm:text-4xl">
                        {brand.name}
                    </h1>
                    <p className="text-base text-slate-300">{brand.tagline}</p>
                    {auth.user && (
                        <p className="text-sm font-medium text-emerald-400">
                            Shared session active: {auth.user.name} ({auth.user.email})
                        </p>
                    )}
                </div>
            </section>

            <section className="mt-8 grid gap-4 sm:grid-cols-3">
                <Card className="border-[var(--brand-border)] bg-white">
                    <CardHeader>
                        <Store className="mb-1 h-5 w-5 text-emerald-600" />
                        <CardTitle className="text-base">Branch-Isolated Stock</CardTitle>
                        <CardDescription>
                            Separate real-time jersey stock for Osogbo and Ilesha branches.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground">
                        Scheduled for Phase 5 implementation.
                    </CardContent>
                </Card>

                <Card className="border-[var(--brand-border)] bg-white">
                    <CardHeader>
                        <ShieldCheck className="mb-1 h-5 w-5 text-emerald-600" />
                        <CardTitle className="text-base">15-Minute Stock Holds</CardTitle>
                        <CardDescription>
                            PostgreSQL row-locked inventory reservations prevent overselling.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground">
                        Scheduled for Phase 5 implementation.
                    </CardContent>
                </Card>

                <Card className="border-[var(--brand-border)] bg-white">
                    <CardHeader>
                        <PackageCheck className="mb-1 h-5 w-5 text-emerald-600" />
                        <CardTitle className="text-base">Swappable Brand Theme</CardTitle>
                        <CardDescription>
                            Temporary athletic tokens ready for official Pitch &amp; Thread branding.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="text-xs text-muted-foreground">
                        Configured via CSS custom properties in resources/css/themes/jersey.css.
                    </CardContent>
                </Card>
            </section>
        </>
    );
}
