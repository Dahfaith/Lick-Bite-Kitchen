import { Head, Link, router, usePage } from '@inertiajs/react';
import { Minus, Plus, Search, Shirt, ShoppingBag, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type BranchSummary = { id: number; name: string; slug: string; city: string };
type Category = { id: number; name: string; slug: string };
type ProductCard = {
    id: number;
    category_id: number;
    name: string;
    slug: string;
    team_or_club: string | null;
    season: string | null;
    base_price: number;
    primary_image: string | null;
    available_stock: number;
    available_sizes: string[];
};
type CartSummary = {
    item_count: number;
    subtotal: number;
    items: {
        id: number;
        name: string;
        variation_label: string;
        quantity: number;
        unit_price: number;
        line_total: number;
    }[];
};

type Props = {
    selectedBranch: BranchSummary | null;
    categories: Category[];
    products: ProductCard[];
    cart: CartSummary | null;
};

const formatNgn = (amount: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(amount);

export default function JerseyShop({ selectedBranch, categories, products, cart }: Props) {
    const { brand } = usePage().props;
    const [activeCategoryId, setActiveCategoryId] = useState<number | 'all'>('all');
    const [search, setSearch] = useState('');

    const filtered = useMemo(() => {
        const term = search.trim().toLowerCase();
        return products.filter((p) => {
            const matchesCategory = activeCategoryId === 'all' || p.category_id === activeCategoryId;
            const matchesSearch =
                term === '' ||
                p.name.toLowerCase().includes(term) ||
                (p.team_or_club ?? '').toLowerCase().includes(term);
            return matchesCategory && matchesSearch;
        });
    }, [products, activeCategoryId, search]);

    const updateQty = (cartItemId: number, quantity: number) => {
        router.patch(`/cart/items/${cartItemId}`, { quantity }, { preserveScroll: true });
    };

    const removeItem = (cartItemId: number) => {
        router.delete(`/cart/items/${cartItemId}`, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Shop Jerseys — PITCH & THREAD" />

            <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 className="text-2xl font-black uppercase">Jersey Catalogue</h1>
                    <p className="text-sm text-slate-600">
                        Live stock for <span className="font-semibold">{selectedBranch?.name ?? 'Select branch'}</span>
                    </p>
                </div>

                <div className="flex flex-wrap gap-2">
                    {brand.branches.map((branch) => (
                        <Button
                            key={branch.id}
                            type="button"
                            size="sm"
                            variant={selectedBranch?.id === branch.id ? 'default' : 'outline'}
                            className={
                                selectedBranch?.id === branch.id
                                    ? 'bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]'
                                    : ''
                            }
                            onClick={() => router.get('/shop', { branch: branch.slug }, { preserveScroll: true })}
                        >
                            {branch.name}
                        </Button>
                    ))}
                </div>
            </div>

            <div className="mt-6 grid gap-8 lg:grid-cols-3">
                <div className="space-y-6 lg:col-span-2">
                    <div className="relative">
                        <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search club, team, or jersey..."
                            className="bg-white pl-9"
                        />
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant={activeCategoryId === 'all' ? 'default' : 'outline'}
                            onClick={() => setActiveCategoryId('all')}
                        >
                            All
                        </Button>
                        {categories.map((cat) => (
                            <Button
                                key={cat.id}
                                type="button"
                                size="sm"
                                variant={activeCategoryId === cat.id ? 'default' : 'outline'}
                                onClick={() => setActiveCategoryId(cat.id)}
                            >
                                {cat.name}
                            </Button>
                        ))}
                    </div>

                    {filtered.length === 0 ? (
                        <Card className="bg-white">
                            <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                No jerseys match your filter yet.
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2">
                            {filtered.map((product) => (
                                <Card key={product.id} className="flex flex-col bg-white">
                                    {product.primary_image ? (
                                        <img
                                            src={
                                                product.primary_image.startsWith('http') ||
                                                product.primary_image.startsWith('/')
                                                    ? product.primary_image
                                                    : `/storage/${product.primary_image}`
                                            }
                                            alt={product.name}
                                            className="h-44 w-full rounded-t-xl object-cover"
                                        />
                                    ) : (
                                        <div className="flex h-44 items-center justify-center rounded-t-xl bg-slate-100 text-slate-400">
                                            <Shirt className="h-10 w-10" />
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
                                                In Stock ({product.available_stock}) &middot;{' '}
                                                {product.available_sizes.join(', ')}
                                            </Badge>
                                        ) : (
                                            <Badge variant="secondary">
                                                Out of stock in {selectedBranch?.name ?? 'branch'}
                                            </Badge>
                                        )}
                                    </CardContent>
                                    <CardFooter>
                                        <Button
                                            asChild
                                            size="sm"
                                            className="w-full bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]"
                                        >
                                            <Link href={`/products/${product.slug}`}>View Sizes &amp; Details</Link>
                                        </Button>
                                    </CardFooter>
                                </Card>
                            ))}
                        </div>
                    )}
                </div>

                <aside className="lg:col-span-1">
                    <Card className="sticky top-20 bg-white">
                        <CardHeader className="border-b pb-3">
                            <CardTitle className="flex items-center justify-between text-base">
                                <span className="flex items-center gap-2">
                                    <ShoppingBag className="h-4 w-4" />
                                    Your Bag ({cart?.item_count ?? 0})
                                </span>
                                {selectedBranch && <Badge variant="outline">{selectedBranch.name}</Badge>}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 pt-4">
                            {!cart || cart.items.length === 0 ? (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    Your bag is empty. Select a jersey and size to begin.
                                </p>
                            ) : (
                                <>
                                    <div className="space-y-3">
                                        {cart.items.map((item) => (
                                            <div
                                                key={item.id}
                                                className="flex items-center justify-between gap-2 border-b border-dashed pb-2 text-sm"
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate font-medium">{item.name}</p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {item.variation_label} &middot; {formatNgn(item.unit_price)}
                                                    </p>
                                                </div>
                                                <div className="flex items-center gap-1">
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="outline"
                                                        className="h-7 w-7"
                                                        onClick={() => updateQty(item.id, item.quantity - 1)}
                                                    >
                                                        <Minus className="h-3 w-3" />
                                                    </Button>
                                                    <span className="w-6 text-center text-xs font-semibold">
                                                        {item.quantity}
                                                    </span>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="outline"
                                                        className="h-7 w-7"
                                                        onClick={() => updateQty(item.id, item.quantity + 1)}
                                                    >
                                                        <Plus className="h-3 w-3" />
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        size="icon"
                                                        variant="ghost"
                                                        className="h-7 w-7 text-destructive"
                                                        onClick={() => removeItem(item.id)}
                                                    >
                                                        <Trash2 className="h-3.5 w-3.5" />
                                                    </Button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>

                                    <div className="flex items-center justify-between pt-2 text-base font-bold">
                                        <span>Subtotal</span>
                                        <span>{formatNgn(cart.subtotal)}</span>
                                    </div>

                                    <Button
                                        asChild
                                        className="w-full bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]"
                                    >
                                        <Link href="/checkout">Proceed to Checkout</Link>
                                    </Button>
                                </>
                            )}
                        </CardContent>
                    </Card>
                </aside>
            </div>
        </>
    );
}
