import { Link, usePage } from '@inertiajs/react';
import { Shirt } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { Button } from '@/components/ui/button';

export default function JerseyLayout({ children }: PropsWithChildren) {
    const { auth, brand } = usePage().props;

    return (
        <div
            data-brand="jersey"
            className="min-h-screen bg-[var(--brand-surface)] text-[var(--brand-primary)]"
        >
            <header className="sticky top-0 z-40 border-b border-slate-800 bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]">
                <div className="mx-auto flex max-w-6xl items-center justify-between px-4 py-3 sm:px-6">
                    <Link href="/" className="flex items-center gap-3">
                        <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-[var(--brand-accent)] text-[var(--brand-accent-foreground)]">
                            <Shirt className="h-5 w-5" />
                        </div>
                        <div className="leading-tight">
                            <span className="block text-base font-black tracking-wider uppercase">
                                {brand.name}
                            </span>
                            <span className="block text-xs text-slate-300">
                                Football Jerseys &middot; Osogbo &amp; Ilesha
                            </span>
                        </div>
                    </Link>

                    <div className="flex items-center gap-2">
                        {auth.user ? (
                            <Button
                                asChild
                                size="sm"
                                className="bg-[var(--brand-accent)] font-semibold text-[var(--brand-accent-foreground)] hover:opacity-90"
                            >
                                <a href={`${brand.mainUrl}/dashboard`}>My Account</a>
                            </Button>
                        ) : (
                            <>
                                <Button
                                    asChild
                                    variant="ghost"
                                    size="sm"
                                    className="text-slate-100 hover:bg-slate-800"
                                >
                                    <a href={`${brand.mainUrl}/login`}>Log in</a>
                                </Button>
                                <Button
                                    asChild
                                    size="sm"
                                    className="bg-[var(--brand-accent)] font-semibold text-[var(--brand-accent-foreground)] hover:opacity-90"
                                >
                                    <a href={`${brand.mainUrl}/register`}>Register</a>
                                </Button>
                            </>
                        )}
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-6xl px-4 py-10 sm:px-6">{children}</main>

            <footer className="mt-16 border-t border-[var(--brand-border)] bg-[var(--brand-surface-muted)] py-6 text-center text-xs text-slate-600">
                &copy; {new Date().getFullYear()} PITCH &amp; THREAD &middot; Osogbo &amp; Ilesha
            </footer>
        </div>
    );
}
