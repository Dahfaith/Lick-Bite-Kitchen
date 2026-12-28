import { Link, usePage } from '@inertiajs/react';
import { CalendarDays, ShoppingBag, UtensilsCrossed } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import { Button } from '@/components/ui/button';

export default function KitchenLayout({ children }: PropsWithChildren) {
    const { auth, brand } = usePage().props;

    return (
        <div
            data-brand="kitchen"
            className="min-h-screen bg-[var(--brand-surface)] text-[var(--brand-primary)]"
        >
            <header className="sticky top-0 z-40 border-b border-[var(--brand-border)] bg-[var(--brand-accent)]/95 backdrop-blur">
                <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-6">
                    <Link href="/" className="flex items-center gap-3">
                        <img
                            src="/images/lick-and-bite-logo.jpg"
                            alt="Lick & Bite Kitchen"
                            className="h-10 w-10 rounded-full border-2 border-[var(--brand-primary)] object-cover"
                        />
                        <div className="leading-tight">
                            <span className="block text-base font-extrabold tracking-tight text-[var(--brand-primary)]">
                                {brand.name}
                            </span>
                            <span className="block text-xs font-medium text-[var(--brand-primary)]/80">
                                Osogbo &amp; Ilesha
                            </span>
                        </div>
                    </Link>

                    <nav className="flex items-center gap-1 sm:gap-2">
                        <Button
                            asChild
                            variant="ghost"
                            size="sm"
                            className="text-[var(--brand-primary)] hover:bg-[var(--brand-primary)]/10"
                        >
                            <Link href="/menu">
                                <UtensilsCrossed className="mr-1.5 h-4 w-4" />
                                Menu
                            </Link>
                        </Button>
                        <Button
                            asChild
                            variant="ghost"
                            size="sm"
                            className="text-[var(--brand-primary)] hover:bg-[var(--brand-primary)]/10"
                        >
                            <Link href="/reserve">
                                <CalendarDays className="mr-1.5 h-4 w-4" />
                                Reserve
                            </Link>
                        </Button>
                        <Button
                            asChild
                            variant="ghost"
                            size="sm"
                            className="text-[var(--brand-primary)] hover:bg-[var(--brand-primary)]/10"
                        >
                            <Link href="/checkout">
                                <ShoppingBag className="mr-1.5 h-4 w-4" />
                                Checkout
                            </Link>
                        </Button>
                    </nav>

                    <div className="flex items-center gap-2">
                        {auth.user ? (
                            <>
                                <Button
                                    asChild
                                    variant="ghost"
                                    size="sm"
                                    className="text-[var(--brand-primary)] hover:bg-[var(--brand-primary)]/10"
                                >
                                    <Link href="/orders">Orders</Link>
                                </Button>
                                <Button
                                    asChild
                                    size="sm"
                                    className="bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)] hover:opacity-90"
                                >
                                    <Link href="/settings/addresses">Account</Link>
                                </Button>
                            </>
                        ) : (
                            <>
                                <Button
                                    asChild
                                    variant="ghost"
                                    size="sm"
                                    className="text-[var(--brand-primary)] hover:bg-[var(--brand-primary)]/10"
                                >
                                    <Link href="/login">Log in</Link>
                                </Button>
                                <Button
                                    asChild
                                    size="sm"
                                    className="bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)] hover:opacity-90"
                                >
                                    <Link href="/register">Register</Link>
                                </Button>
                            </>
                        )}
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-6xl px-4 py-8 sm:px-6">{children}</main>

            <footer className="mt-16 border-t border-[var(--brand-border)] bg-[var(--brand-surface-muted)] py-6 text-center text-xs text-[var(--brand-primary)]/75">
                &copy; {new Date().getFullYear()} Lick &amp; Bite Kitchen &middot; Osogbo &amp; Ilesha
            </footer>
        </div>
    );
}
