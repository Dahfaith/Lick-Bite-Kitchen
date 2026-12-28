import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarDays, MapPin, Plus, UtensilsCrossed } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';

type BranchSummary = { id: number; name: string; slug: string; city: string };
type Category = { id: number; name: string; slug: string; description: string | null; image_path: string | null };
type MenuItemCard = {
    id: number;
    category_id: number;
    name: string;
    slug: string;
    description: string | null;
    price: number;
    image_path: string | null;
    is_featured: boolean;
    prep_time_minutes: number | null;
    is_available: boolean;
    unavailability_reason: string | null;
};

type Props = {
    selectedBranch?: BranchSummary | null;
    categories?: Category[];
    featuredItems?: MenuItemCard[];
};

const formatNgn = (amount: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(amount);

export default function KitchenHome({ selectedBranch, categories = [], featuredItems = [] }: Props) {
    const { brand } = usePage().props;

    const addToCart = (menuItemId: number) => {
        if (!selectedBranch) return;
        router.post(
            '/cart/items',
            { branch_id: selectedBranch.id, menu_item_id: menuItemId, quantity: 1 },
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Lick & Bite Kitchen — Order Online & Reserve" />

            <section className="rounded-2xl border border-[var(--brand-border)] bg-[var(--brand-accent)] p-6 shadow-sm sm:p-10">
                <div className="flex flex-col items-start gap-6 sm:flex-row sm:items-center sm:justify-between">
                    <div className="max-w-2xl space-y-4">
                        <Badge className="bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]">
                            <MapPin className="mr-1 h-3.5 w-3.5" />
                            {selectedBranch ? `${selectedBranch.name} Branch` : 'Osogbo & Ilesha'}
                        </Badge>
                        <h1 className="text-3xl font-black tracking-tight text-[var(--brand-primary)] sm:text-4xl">
                            {brand.name}
                        </h1>
                        <p className="text-base text-[var(--brand-primary)]/85">{brand.tagline}</p>

                        <div className="flex flex-wrap gap-3 pt-1">
                            <Button
                                asChild
                                size="lg"
                                className="bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)] hover:opacity-90"
                            >
                                <Link href="/menu">
                                    <UtensilsCrossed className="mr-2 h-4 w-4" />
                                    Browse Menu &amp; Order
                                </Link>
                            </Button>
                            <Button
                                asChild
                                size="lg"
                                variant="outline"
                                className="border-[var(--brand-primary)] bg-white/80 text-[var(--brand-primary)] hover:bg-white"
                            >
                                <Link href="/reserve">
                                    <CalendarDays className="mr-2 h-4 w-4" />
                                    Book a Table
                                </Link>
                            </Button>
                        </div>

                        {brand.branches.length > 1 && (
                            <div className="flex flex-wrap items-center gap-2 pt-2 text-xs">
                                <span className="font-semibold text-[var(--brand-primary)]">Switch branch:</span>
                                {brand.branches.map((branch) => (
                                    <Button
                                        key={branch.id}
                                        type="button"
                                        size="sm"
                                        variant={selectedBranch?.id === branch.id ? 'default' : 'outline'}
                                        className={
                                            selectedBranch?.id === branch.id
                                                ? 'bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]'
                                                : 'border-[var(--brand-primary)]/40 bg-white/70 text-[var(--brand-primary)]'
                                        }
                                        onClick={() => router.get('/', { branch: branch.slug }, { preserveScroll: true })}
                                    >
                                        {branch.name}
                                    </Button>
                                ))}
                            </div>
                        )}
                    </div>

                    <img
                        src="/images/lick-and-bite-logo.jpg"
                        alt="Lick & Bite Kitchen Logo"
                        className="h-28 w-28 rounded-2xl border-4 border-[var(--brand-primary)] object-cover shadow-md sm:h-36 sm:w-36"
                    />
                </div>
            </section>

            {categories.length > 0 && (
                <section className="mt-10">
                    <div className="mb-4 flex items-center justify-between">
                        <h2 className="text-xl font-bold">Menu Categories</h2>
                        <Link href="/menu" className="text-sm font-semibold underline">
                            View full menu
                        </Link>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {categories.map((cat) => (
                            <Link key={cat.id} href={`/menu?category=${cat.slug}`}>
                                <Card className="h-full border-[var(--brand-border)] bg-white transition hover:shadow-md">
                                    <CardHeader className="pb-2">
                                        <CardTitle className="text-base text-[var(--brand-primary)]">{cat.name}</CardTitle>
                                        {cat.description && (
                                            <CardDescription className="line-clamp-2 text-xs">
                                                {cat.description}
                                            </CardDescription>
                                        )}
                                    </CardHeader>
                                </Card>
                            </Link>
                        ))}
                    </div>
                </section>
            )}

            {featuredItems.length > 0 && (
                <section className="mt-10">
                    <h2 className="mb-4 text-xl font-bold">Featured Dishes</h2>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {featuredItems.map((item) => (
                            <Card key={item.id} className="flex flex-col border-[var(--brand-border)] bg-white">
                                {item.image_path && (
                                    <img
                                        src={item.image_path.startsWith('http') || item.image_path.startsWith('/') ? item.image_path : `/storage/${item.image_path}`}
                                        alt={item.name}
                                        className="h-44 w-full rounded-t-xl object-cover"
                                    />
                                )}
                                <CardHeader className="flex-1">
                                    <div className="flex items-start justify-between gap-2">
                                        <CardTitle className="text-base text-[var(--brand-primary)]">{item.name}</CardTitle>
                                        <span className="font-bold text-[var(--brand-primary)]">
                                            {formatNgn(item.price)}
                                        </span>
                                    </div>
                                    {item.description && (
                                        <CardDescription className="text-xs">{item.description}</CardDescription>
                                    )}
                                </CardHeader>
                                <CardFooter>
                                    {item.is_available ? (
                                        <Button
                                            type="button"
                                            size="sm"
                                            className="w-full bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]"
                                            onClick={() => addToCart(item.id)}
                                        >
                                            <Plus className="mr-1 h-4 w-4" />
                                            Add to Cart
                                        </Button>
                                    ) : (
                                        <Badge variant="secondary" className="w-full justify-center py-1.5">
                                            {item.unavailability_reason ?? 'Unavailable'}
                                        </Badge>
                                    )}
                                </CardFooter>
                            </Card>
                        ))}
                    </div>
                </section>
            )}
        </>
    );
}
