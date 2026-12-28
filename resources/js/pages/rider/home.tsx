import { Head } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';

export default function RiderHome() {
    return (
        <>
            <Head title="Dispatch Rider Portal" />

            <Card className="border-slate-800 bg-slate-900 text-slate-100">
                <CardHeader>
                    <Badge className="w-fit bg-emerald-500 text-slate-950">
                        Phase 2 Foundation
                    </Badge>
                    <CardTitle className="mt-2 text-lg">Dispatch Rider Interface</CardTitle>
                    <CardDescription className="text-slate-400">
                        Mobile-first delivery assignments and live GPS updates will be enabled in
                        Phase 6.
                    </CardDescription>
                </CardHeader>
                <CardContent className="text-sm text-slate-300">
                    Route verified on main domain under <code>/rider</code>.
                </CardContent>
            </Card>
        </>
    );
}
