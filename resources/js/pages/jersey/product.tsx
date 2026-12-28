import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft, Shirt, ShoppingBag } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type BranchSummary = { id: number; name: string; slug: string; city: string };
type VariationOption = {
    id: number;
    sku: string;
    size: string;
    edition: string | null;
    color: string | null;
    label: string;
    price: number;
    available_stock: number;
    low_stock: boolean;
};
type ProductDetail = {
    id: number;
    name: string;
    slug: string;
    team_or_club: string | null;
    season: string | null;
    description: string | null;
    base_price: number;
    images: { id: number; image_path: string; alt_text: string }[];
    variations: VariationOption[];
};

type Props = {
    selectedBranch: BranchSummary | null;
    product: ProductDetail;
};

const formatNgn = (amount: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN', maximumFractionDigits: 0 }).format(amount);

export default function JerseyProductDetail({ selectedBranch, product }: Props) {
    const { brand } = usePage().props;
    const firstAvailable = product.variations.find((v) => v.available_stock > 0) ?? product.variations[0];
    const [activeImageIndex, setActiveImageIndex] = useState(0);

    const form = useForm({
        branch_id: selectedBranch?.id ?? 0,
        jersey_variation_id: firstAvailable?.id ?? 0,
        quantity: 1,
    });

    const selectedVariation = product.variations.find((v) => v.id === form.data.jersey_variation_id);
    const displayPrice = selectedVariation?.price ?? product.base_price;
    const activeImage = product.images[activeImageIndex]?.image_path;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/cart/items', { preserveScroll: true });
    };

    return (
        <>
            <Head title={`${product.name} — PITCH & THREAD`} />

            <div className="mb-4">
                <Button asChild variant="ghost" size="sm">
                    <Link href="/shop">
                        <ArrowLeft className="mr-1.5 h-4 w-4" />
                        Back to Catalogue
                    </Link>
                </Button>
            </div>

            <div className="grid gap-8 lg:grid-cols-2">
                <div className="space-y-3">
                    <Card className="overflow-hidden bg-white">
                        {activeImage ? (
                            <img
                                src={
                                    activeImage.startsWith('http') || activeImage.startsWith('/')
                                        ? activeImage
                                        : `/storage/${activeImage}`
                                }
                                alt={product.name}
                                className="h-96 w-full object-cover"
                            />
                        ) : (
                            <div className="flex h-96 items-center justify-center bg-slate-100 text-slate-400">
                                <Shirt className="h-20 w-20" />
                            </div>
                        )}
                    </Card>

                    {product.images.length > 1 && (
                        <div className="flex gap-2 overflow-x-auto">
                            {product.images.map((img, idx) => (
                                <button
                                    key={img.id}
                                    type="button"
                                    onClick={() => setActiveImageIndex(idx)}
                                    className={`h-16 w-16 overflow-hidden rounded-lg border-2 ${
                                        idx === activeImageIndex ? 'border-emerald-500' : 'border-transparent'
                                    }`}
                                >
                                    <img
                                        src={
                                            img.image_path.startsWith('http') || img.image_path.startsWith('/')
                                                ? img.image_path
                                                : `/storage/${img.image_path}`
                                        }
                                        alt={img.alt_text}
                                        className="h-full w-full object-cover"
                                    />
                                </button>
                            ))}
                        </div>
                    )}
                </div>

                <Card className="bg-white">
                    <CardContent className="space-y-5 p-6">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span className="text-xs font-semibold tracking-wider text-slate-500 uppercase">
                                {[product.team_or_club, product.season].filter(Boolean).join(' · ')}
                            </span>
                            <div className="flex gap-1">
                                {brand.branches.map((branch) => (
                                    <Button
                                        key={branch.id}
                                        type="button"
                                        size="sm"
                                        variant={selectedBranch?.id === branch.id ? 'default' : 'outline'}
                                        onClick={() =>
                                            router.get(`/products/${product.slug}`, { branch: branch.slug })
                                        }
                                    >
                                        {branch.name}
                                    </Button>
                                ))}
                            </div>
                        </div>

                        <div>
                            <h1 className="text-2xl font-black">{product.name}</h1>
                            <p className="mt-1 text-2xl font-bold text-emerald-700">{formatNgn(displayPrice)}</p>
                        </div>

                        {product.description && <p className="text-sm text-slate-600">{product.description}</p>}

                        <form onSubmit={submit} className="space-y-5">
                            <div className="space-y-2">
                                <Label>
                                    Select Size / Variation ({selectedBranch?.name ?? 'Branch'} Stock)
                                </Label>
                                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                    {product.variations.map((variation) => {
                                        const isSelected = form.data.jersey_variation_id === variation.id;
                                        const outOfStock = variation.available_stock <= 0;
                                        return (
                                            <button
                                                key={variation.id}
                                                type="button"
                                                disabled={outOfStock}
                                                onClick={() => form.setData('jersey_variation_id', variation.id)}
                                                className={`rounded-lg border p-2.5 text-left text-xs transition ${
                                                    outOfStock
                                                        ? 'cursor-not-allowed border-slate-200 bg-slate-50 text-slate-400 line-through'
                                                        : isSelected
                                                          ? 'border-slate-900 bg-slate-900 text-white'
                                                          : 'border-slate-300 bg-white hover:border-slate-900'
                                                }`}
                                            >
                                                <div className="font-bold">{variation.label}</div>
                                                <div className="mt-0.5 text-[11px] opacity-80">
                                                    {outOfStock
                                                        ? 'Out of stock'
                                                        : `${variation.available_stock} in stock`}
                                                </div>
                                            </button>
                                        );
                                    })}
                                </div>
                                <InputError message={form.errors.jersey_variation_id} />
                            </div>

                            {selectedVariation && (
                                <div className="flex items-center gap-2 text-xs text-slate-600">
                                    <span>SKU: {selectedVariation.sku}</span>
                                    {selectedVariation.low_stock && (
                                        <Badge className="bg-amber-100 text-amber-900">Low Stock</Badge>
                                    )}
                                </div>
                            )}

                            <div className="w-32 space-y-1.5">
                                <Label htmlFor="quantity">Quantity</Label>
                                <Input
                                    id="quantity"
                                    type="number"
                                    min={1}
                                    max={Math.max(1, selectedVariation?.available_stock ?? 1)}
                                    value={form.data.quantity}
                                    onChange={(e) => form.setData('quantity', Number(e.target.value))}
                                />
                                <InputError message={form.errors.quantity} />
                            </div>

                            <div className="flex flex-wrap gap-3">
                                <Button
                                    type="submit"
                                    disabled={
                                        form.processing ||
                                        !selectedVariation ||
                                        selectedVariation.available_stock <= 0
                                    }
                                    className="flex-1 bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]"
                                >
                                    <ShoppingBag className="mr-2 h-4 w-4" />
                                    Add to Bag
                                </Button>
                                <Button asChild variant="outline">
                                    <Link href="/checkout">Go to Checkout</Link>
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
