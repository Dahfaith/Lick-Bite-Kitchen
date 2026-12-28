import { Bike } from 'lucide-react';
import type { PropsWithChildren } from 'react';

export default function RiderLayout({ children }: PropsWithChildren) {
    return (
        <div className="min-h-screen bg-slate-950 text-slate-50">
            <header className="border-b border-slate-800 bg-slate-900 px-4 py-3">
                <div className="mx-auto flex max-w-lg items-center gap-2.5">
                    <div className="flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-500 text-slate-950">
                        <Bike className="h-5 w-5" />
                    </div>
                    <div className="leading-tight">
                        <span className="block text-sm font-bold tracking-wide uppercase">
                            Dispatch Rider Portal
                        </span>
                        <span className="block text-xs text-slate-400">
                            Lick &amp; Bite Kitchen &middot; PITCH &amp; THREAD
                        </span>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-lg px-4 py-6">{children}</main>
        </div>
    );
}
