import { Head, Link, router, usePage } from '@inertiajs/react';
import { Minus, Plus, Search, ShoppingBag, Trash2 } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

type BranchSummary = { id: number; name: string; slug: string; city: string };
type Category = { id: number; name: string; slug: string; description: string | null };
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
type CartItemSummary = {
    id: number;
    menu_item_id: number;
    name: string;
    quantity: number;
    unit_price: number;
    line_total: number;
    is_available: boolean;
};
type CartSummary = {
    id: number | null;
    branch_id: number;
    item_count: number;
    subtotal: number;
    items: CartItemSummary[];
};

type Props = {
    selectedBranch: BranchSummary | null;
    categories: Category[];
    items: MenuItemCard[];
    cart: CartSummary | null;
};

const formatNgn = (amount: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(amount);

export default function KitchenMenu({ selectedBranch, categories, items, cart }: Props) {
    const { brand } = usePage().props;
    const [activeCategoryId, setActiveCategoryId] = useState<number | 'all'>('all');
    const [search, setSearch] = useState('');

    const filteredItems = useMemo(() => {
        const term = search.trim().toLowerCase();
        return items.filter((item) => {
            const matchesCategory = activeCategoryId === 'all' || item.category_id === activeCategoryId;
            const matchesSearch =
                term === '' ||
                item.name.toLowerCase().includes(term) ||
                (item.description ?? '').toLowerCase().includes(term);
            return matchesCategory && matchesSearch;
        });
    }, [items, activeCategoryId, search]);

    const addItem = (menuItemId: number) => {
        if (!selectedBranch) return;
        router.post('/cart/items', { branch_id: selectedBranch.id, menu_item_id: menuItemId, quantity: 1 }, { preserveScroll: true });
    };

    const updateQty = (cartItemId: number, quantity: number) => {
        router.patch(`/cart/items/${cartItemId}`, { quantity }, { preserveScroll: true });
    };

    const removeItem = (cartItemId: number) => {
        router.delete(`/cart/items/${cartItemId}`, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Menu — Lick & Bite Kitchen" />

            <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 className="text-2xl font-black text-[var(--brand-primary)]">Our Menu</h1>
                    <p className="text-sm text-[var(--brand-primary)]/75">
                        Same menu and prices in Osogbo &amp; Ilesha &middot; Ordering from{' '}
                        <span className="font-semibold">{selectedBranch?.name ?? 'Select a branch'}</span>
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    {brand.branches.map((branch) => (
                        <Button
                            key={branch.id}
                            type="button"
                            size="sm"
                            variant={selectedBranch?.id === branch.id ? 'default' : 'outline'}
                            className={
                                selectedBranch?.id === branch.id
                                    ? 'bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]'
                                    : 'border-[var(--brand-border)]'
                            }
                            onClick={() => router.get('/menu', { branch: branch.slug }, { preserveScroll: true })}
                        >
                            {branch.name}
                        </Button>
                    ))}
                </div>
            </div>

            <div className="mt-6 grid gap-8 lg:grid-cols-3">
                <div className="space-y-6 lg:col-span-2">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Search dishes..."
                                className="bg-white pl-9"
                            />
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant={activeCategoryId === 'all' ? 'default' : 'outline'}
                            className={activeCategoryId === 'all' ? 'bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]' : ''}
                            onClick={() => setActiveCategoryId('all')}
                        >
                            All
                        </Button>
                        {categories.map((category) => (
                            <Button
                                key={category.id}
                                type="button"
                                size="sm"
                                variant={activeCategoryId === category.id ? 'default' : 'outline'}
                                className={
                                    activeCategoryId === category.id
                                        ? 'bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]'
                                        : ''
                                }
                                onClick={() => setActiveCategoryId(category.id)}
                            >
                                {category.name}
                            </Button>
                        ))}
                    </div>

                    {filteredItems.length === 0 ? (
                        <Card className="border-[var(--brand-border)] bg-white">
                            <CardContent className="py-10 text-center text-sm text-muted-foreground">
                                No dishes match your filter yet.
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="grid gap-4 sm:grid-cols-2">
                            {filteredItems.map((item) => (
                                <Card key={item.id} className="flex flex-col border-[var(--brand-border)] bg-white">
                                    {item.image_path && (
                                        <img
                                            src={item.image_path.startsWith('http') || item.image_path.startsWith('/') ? item.image_path : `/storage/${item.image_path}`}
                                            alt={item.name}
                                            className="h-40 w-full rounded-t-xl object-cover"
                                        />
                                    )}
                                    <CardHeader className="flex-1 pb-2">
                                        <div className="flex items-start justify-between gap-2">
                                            <CardTitle className="text-base text-[var(--brand-primary)]">
                                                {item.name}
                                            </CardTitle>
                                            <span className="shrink-0 font-bold text-[var(--brand-primary)]">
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
                                                onClick={() => addItem(item.id)}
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
                    )}
                </div>

                <aside className="lg:col-span-1">
                    <Card className="sticky top-20 border-[var(--brand-border)] bg-white">
                        <CardHeader className="border-b border-[var(--brand-border)] pb-3">
                            <CardTitle className="flex items-center justify-between text-base text-[var(--brand-primary)]">
                                <span className="flex items-center gap-2">
                                    <ShoppingBag className="h-4 w-4" />
                                    Your Order ({cart?.item_count ?? 0})
                                </span>
                                {selectedBranch && <Badge variant="outline">{selectedBranch.name}</Badge>}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 pt-4">
                            {!cart || cart.items.length === 0 ? (
                                <p className="py-6 text-center text-sm text-muted-foreground">
                                    Your cart is empty. Add meals from the menu to get started.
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
                                                        {formatNgn(item.unit_price)} &times; {item.quantity}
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
