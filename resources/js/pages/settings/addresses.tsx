import { Head, router, useForm } from '@inertiajs/react';
import { MapPin, Star, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type BranchOption = {
    id: number;
    name: string;
    slug: string;
    city: string;
    state: string;
};

type SavedAddress = {
    id: number;
    branch_id: number | null;
    label: string;
    recipient_name: string;
    phone: string;
    address_line: string;
    landmark: string | null;
    city: string;
    state: string;
    is_default: boolean;
    branch?: BranchOption | null;
};

type Props = {
    addresses: SavedAddress[];
    branches: BranchOption[];
};

export default function Addresses({ addresses, branches }: Props) {
    const form = useForm({
        branch_id: branches[0]?.id ? String(branches[0].id) : '',
        label: 'Home',
        recipient_name: '',
        phone: '',
        address_line: '',
        landmark: '',
        city: branches[0]?.city ?? 'Osogbo',
        state: branches[0]?.state ?? 'Osun',
        is_default: addresses.length === 0,
    });

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/settings/addresses', {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('recipient_name', 'phone', 'address_line', 'landmark');
            },
        });
    };

    return (
        <>
            <Head title="Saved Delivery Addresses" />

            <div className="space-y-8">
                <Heading
                    title="Saved Delivery Addresses"
                    description="Manage delivery addresses shared across Lick & Bite Kitchen and PITCH & THREAD"
                />

                <div className="space-y-4">
                    {addresses.length === 0 ? (
                        <Card>
                            <CardContent className="py-8 text-center text-sm text-muted-foreground">
                                No saved addresses yet. Add your first delivery address below.
                            </CardContent>
                        </Card>
                    ) : (
                        addresses.map((address) => (
                            <Card key={address.id}>
                                <CardHeader className="flex flex-row items-start justify-between space-y-0 pb-2">
                                    <div>
                                        <CardTitle className="flex items-center gap-2 text-base">
                                            <MapPin className="h-4 w-4 text-muted-foreground" />
                                            {address.label}
                                            {address.is_default && (
                                                <Badge variant="secondary">Default</Badge>
                                            )}
                                        </CardTitle>
                                        <CardDescription>
                                            {address.recipient_name} &middot; {address.phone}
                                        </CardDescription>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {!address.is_default && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    router.patch(
                                                        `/settings/addresses/${address.id}/default`,
                                                        {},
                                                        { preserveScroll: true },
                                                    )
                                                }
                                            >
                                                <Star className="mr-1 h-3.5 w-3.5" />
                                                Set default
                                            </Button>
                                        )}
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            className="text-destructive hover:text-destructive"
                                            onClick={() =>
                                                router.delete(`/settings/addresses/${address.id}`, {
                                                    preserveScroll: true,
                                                })
                                            }
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </div>
                                </CardHeader>
                                <CardContent className="text-sm text-muted-foreground">
                                    <p>{address.address_line}</p>
                                    {address.landmark && <p>Landmark: {address.landmark}</p>}
                                    <p>
                                        {address.city}, {address.state}
                                        {address.branch ? ` (${address.branch.name} Branch)` : ''}
                                    </p>
                                </CardContent>
                            </Card>
                        ))
                    )}
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Add New Address</CardTitle>
                        <CardDescription>
                            Save an address for faster checkout in Osogbo or Ilesha.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="label">Label</Label>
                                    <Input
                                        id="label"
                                        value={form.data.label}
                                        onChange={(e) => form.setData('label', e.target.value)}
                                        placeholder="Home, Work, Hostel"
                                        required
                                    />
                                    <InputError message={form.errors.label} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="branch_id">Preferred Branch</Label>
                                    <select
                                        id="branch_id"
                                        value={form.data.branch_id}
                                        onChange={(e) => {
                                            const selected = branches.find(
                                                (b) => String(b.id) === e.target.value,
                                            );
                                            form.setData('branch_id', e.target.value);
                                            if (selected) {
                                                form.setData('city', selected.city);
                                                form.setData('state', selected.state);
                                            }
                                        }}
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs"
                                    >
                                        <option value="">Select branch (optional)</option>
                                        {branches.map((branch) => (
                                            <option key={branch.id} value={branch.id}>
                                                {branch.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={form.errors.branch_id} />
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="recipient_name">Recipient Name</Label>
                                    <Input
                                        id="recipient_name"
                                        value={form.data.recipient_name}
                                        onChange={(e) =>
                                            form.setData('recipient_name', e.target.value)
                                        }
                                        required
                                    />
                                    <InputError message={form.errors.recipient_name} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="phone">Phone Number</Label>
                                    <Input
                                        id="phone"
                                        value={form.data.phone}
                                        onChange={(e) => form.setData('phone', e.target.value)}
                                        placeholder="080XXXXXXXX"
                                        required
                                    />
                                    <InputError message={form.errors.phone} />
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="address_line">Street Address</Label>
                                <Input
                                    id="address_line"
                                    value={form.data.address_line}
                                    onChange={(e) => form.setData('address_line', e.target.value)}
                                    required
                                />
                                <InputError message={form.errors.address_line} />
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="landmark">Nearest Landmark (Optional)</Label>
                                    <Input
                                        id="landmark"
                                        value={form.data.landmark}
                                        onChange={(e) => form.setData('landmark', e.target.value)}
                                    />
                                    <InputError message={form.errors.landmark} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="city">City</Label>
                                    <Input
                                        id="city"
                                        value={form.data.city}
                                        onChange={(e) => form.setData('city', e.target.value)}
                                        required
                                    />
                                    <InputError message={form.errors.city} />
                                </div>
                            </div>

                            <div className="flex items-center space-x-2">
                                <Checkbox
                                    id="is_default"
                                    checked={form.data.is_default}
                                    onCheckedChange={(checked) =>
                                        form.setData('is_default', checked === true)
                                    }
                                />
                                <Label htmlFor="is_default" className="text-sm font-normal">
                                    Set as my default delivery address
                                </Label>
                            </div>

                            <Button type="submit" disabled={form.processing}>
                                Save Address
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
