import { Head, Link, router, usePage } from '@inertiajs/react';
import { MapPin, Shirt, Store } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';

type BranchSummary = { id: number; name: string; slug: string; city: string };
type Category = { id: number; name: string; slug: string; description: string | null };
type ProductCard = {
    id: number;
    name: string;
    slug: string;
    team_or_club: string | null;
    season: string | null;
    base_price: number;
    primary_image: string | null;
    available_stock: number;
    available_sizes: string[];
};

type Props = {
    selectedBranch?: BranchSummary | null;
    categories?: Category[];
    featuredProducts?: ProductCard[];
};

const formatNgn = (amount: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(amount);

export default function JerseyHome({ selectedBranch, categories = [], featuredProducts = [] }: Props) {
    const { brand } = usePage().props;

    return (
        <>
            <Head title="PITCH & THREAD — Football Jerseys" />

            <section className="rounded-2xl border border-slate-800 bg-[var(--brand-primary)] p-6 text-[var(--brand-primary-foreground)] shadow-sm sm:p-10">
                <div className="max-w-2xl space-y-4">
                    <Badge className="bg-[var(--brand-accent)] font-semibold text-[var(--brand-accent-foreground)]">
                        <MapPin className="mr-1 h-3.5 w-3.5" />
                        {selectedBranch ? `Showing ${selectedBranch.name} Branch Stock` : 'Osogbo & Ilesha'}
                    </Badge>
                    <h1 className="text-3xl font-black tracking-tight uppercase sm:text-4xl">{brand.name}</h1>
                    <p className="text-base text-slate-300">{brand.tagline}</p>

                    <div className="flex flex-wrap gap-3 pt-1">
                        <Button
                            asChild
                            size="lg"
                            className="bg-[var(--brand-accent)] font-bold text-[var(--brand-accent-foreground)] hover:opacity-90"
                        >
                            <Link href="/shop">
                                <Store className="mr-2 h-4 w-4" />
                                Shop All Jerseys
                            </Link>
                        </Button>
                    </div>

                    {brand.branches.length > 1 && (
                        <div className="flex flex-wrap items-center gap-2 pt-2 text-xs">
                            <span className="font-semibold text-slate-300">Select branch stock:</span>
                            {brand.branches.map((branch) => (
                                <Button
                                    key={branch.id}
                                    type="button"
                                    size="sm"
                                    variant={selectedBranch?.id === branch.id ? 'default' : 'outline'}
                                    className={
                                        selectedBranch?.id === branch.id
                                            ? 'bg-[var(--brand-accent)] font-semibold text-[var(--brand-accent-foreground)]'
                                            : 'border-slate-600 bg-transparent text-slate-200 hover:bg-slate-800'
                                    }
                                    onClick={() => router.get('/', { branch: branch.slug }, { preserveScroll: true })}
                                >
                                    {branch.name}
                                </Button>
                            ))}
                        </div>
                    )}
                </div>
            </section>

            {categories.length > 0 && (
                <section className="mt-10">
                    <div className="mb-4 flex items-center justify-between">
                        <h2 className="text-xl font-bold">Collections</h2>
                        <Link href="/shop" className="text-sm font-semibold underline">
                            View all
                        </Link>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {categories.map((cat) => (
                            <Link key={cat.id} href={`/shop?category=${cat.slug}`}>
                                <Card className="h-full border-[var(--brand-border)] bg-white transition hover:shadow-md">
                                    <CardHeader className="pb-2">
                                        <CardTitle className="text-base">{cat.name}</CardTitle>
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

            {featuredProducts.length > 0 && (
                <section className="mt-10">
                    <h2 className="mb-4 text-xl font-bold">Featured Jerseys</h2>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {featuredProducts.map((product) => (
                            <Card key={product.id} className="flex flex-col border-[var(--brand-border)] bg-white">
                                {product.primary_image ? (
                                    <img
                                        src={
                                            product.primary_image.startsWith('http') || product.primary_image.startsWith('/')
                                                ? product.primary_image
                                                : `/storage/${product.primary_image}`
                                        }
                                        alt={product.name}
                                        className="h-48 w-full rounded-t-xl object-cover"
                                    />
                                ) : (
                                    <div className="flex h-48 items-center justify-center rounded-t-xl bg-slate-100 text-slate-400">
                                        <Shirt className="h-12 w-12" />
                                    </div>
                                )}
                                <CardHeader className="flex-1 pb-2">
                                    <div className="flex items-start justify-between gap-2">
                                        <CardTitle className="text-base">{product.name}</CardTitle>
                                        <span className="shrink-0 font-bold">{formatNgn(product.base_price)}</span>
                                    </div>
                                    <CardDescription className="text-xs">
                                        {[product.team_or_club, product.season].filter(Boolean).join(' · ')}
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="pb-2">
                                    {product.available_stock > 0 ? (
                                        <Badge className="bg-emerald-100 text-emerald-900">
                                            In Stock ({product.available_stock}) &middot; Sizes:{' '}
                                            {product.available_sizes.join(', ')}
                                        </Badge>
                                    ) : (
                                        <Badge variant="secondary">
                                            Out of stock in {selectedBranch?.name ?? 'selected branch'}
                                        </Badge>
                                    )}
                                </CardContent>
                                <CardFooter>
                                    <Button
                                        asChild
                                        size="sm"
                                        className="w-full bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]"
                                    >
                                        <Link href={`/products/${product.slug}`}>Select Size &amp; Buy</Link>
                                    </Button>
                                </CardFooter>
                            </Card>
                        ))}
                    </div>
                </section>
            )}
        </>
    );
}
