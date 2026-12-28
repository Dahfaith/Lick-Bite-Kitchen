import { Head, useForm, usePage } from '@inertiajs/react';
import { CalendarDays, CheckCircle2, Clock } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type BranchReservationInfo = {
    id: number;
    name: string;
    slug: string;
    city: string;
    reservations_configured: boolean;
    slot_minutes: number | null;
    capacity: number | null;
};

type ConfirmedReservation = {
    reference: string;
    branch: string;
    date: string;
    time: string;
    guest_count: number;
    status: string;
};

type SlotOption = { time: string; remaining_capacity: number };

type Props = {
    branches: BranchReservationInfo[];
    confirmedReservation?: ConfirmedReservation | null;
};

export default function KitchenReserve({ branches, confirmedReservation }: Props) {
    const { auth } = usePage().props;
    const today = new Date().toISOString().split('T')[0];

    const form = useForm({
        branch_id: branches[0]?.id ? String(branches[0].id) : '',
        customer_name: auth.user?.name ?? '',
        customer_phone: '',
        customer_email: auth.user?.email ?? '',
        reservation_date: today,
        reservation_time: '',
        guest_count: '2',
        special_requests: '',
    });

    const [slots, setSlots] = useState<SlotOption[]>([]);
    const [slotState, setSlotState] = useState<'idle' | 'loading' | 'unconfigured' | 'closed' | 'ready'>('idle');

    const selectedBranch = branches.find((b) => String(b.id) === form.data.branch_id);

    useEffect(() => {
        if (!form.data.branch_id || !form.data.reservation_date) return;
        if (!selectedBranch?.reservations_configured) {
            setSlots([]);
            setSlotState('unconfigured');
            return;
        }

        let cancelled = false;
        setSlotState('loading');

        fetch(`/reserve/slots?branch_id=${form.data.branch_id}&date=${form.data.reservation_date}`)
            .then((res) => res.json())
            .then((data: { configured: boolean; closed: boolean; slots: SlotOption[] }) => {
                if (cancelled) return;
                if (!data.configured) {
                    setSlots([]);
                    setSlotState('unconfigured');
                } else if (data.closed) {
                    setSlots([]);
                    setSlotState('closed');
                } else {
                    setSlots(data.slots);
                    setSlotState('ready');
                }
            })
            .catch(() => {
                if (!cancelled) setSlotState('idle');
            });

        return () => {
            cancelled = true;
        };
    }, [form.data.branch_id, form.data.reservation_date, selectedBranch?.reservations_configured]);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/reserve', { preserveScroll: true });
    };

    return (
        <>
            <Head title="Book a Table — Lick & Bite Kitchen" />

            <div className="mx-auto max-w-2xl space-y-6">
                <div>
                    <h1 className="text-2xl font-black text-[var(--brand-primary)]">Dine-In Reservations</h1>
                    <p className="text-sm text-[var(--brand-primary)]/75">
                        Reserve a table at our Osogbo or Ilesha branch.
                    </p>
                </div>

                {confirmedReservation && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-950">
                        <CheckCircle2 className="h-4 w-4 text-emerald-700" />
                        <AlertTitle>Reservation Request Received ({confirmedReservation.reference})</AlertTitle>
                        <AlertDescription>
                            {confirmedReservation.guest_count} guest(s) at {confirmedReservation.branch} on{' '}
                            {confirmedReservation.date} at {confirmedReservation.time} — Status:{' '}
                            <strong>{confirmedReservation.status}</strong>.
                        </AlertDescription>
                    </Alert>
                )}

                <Card className="border-[var(--brand-border)] bg-white">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <CalendarDays className="h-4 w-4" />
                            Reservation Details
                        </CardTitle>
                        <CardDescription>
                            Available times and seating capacity reflect each branch&apos;s configured schedule.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form onSubmit={submit} className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="branch_id">Branch</Label>
                                    <select
                                        id="branch_id"
                                        value={form.data.branch_id}
                                        onChange={(e) => {
                                            form.setData('branch_id', e.target.value);
                                            form.setData('reservation_time', '');
                                        }}
                                        className="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm"
                                        required
                                    >
                                        {branches.map((branch) => (
                                            <option key={branch.id} value={branch.id}>
                                                {branch.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={form.errors.branch_id} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="reservation_date">Date</Label>
                                    <Input
                                        id="reservation_date"
                                        type="date"
                                        min={today}
                                        value={form.data.reservation_date}
                                        onChange={(e) => {
                                            form.setData('reservation_date', e.target.value);
                                            form.setData('reservation_time', '');
                                        }}
                                        required
                                    />
                                    <InputError message={form.errors.reservation_date} />
                                </div>
                            </div>

                            {slotState === 'unconfigured' && (
                                <Alert>
                                    <Clock className="h-4 w-4" />
                                    <AlertTitle>Reservation schedule pending configuration</AlertTitle>
                                    <AlertDescription>
                                        Online reservation hours and capacity for {selectedBranch?.name} have not been
                                        configured by management yet.
                                    </AlertDescription>
                                </Alert>
                            )}

                            {slotState === 'closed' && (
                                <Alert>
                                    <Clock className="h-4 w-4" />
                                    <AlertTitle>Closed on selected date</AlertTitle>
                                    <AlertDescription>
                                        Please choose another date for {selectedBranch?.name}.
                                    </AlertDescription>
                                </Alert>
                            )}

                            {slotState === 'ready' && (
                                <div className="space-y-1.5">
                                    <Label>Available Time Slots</Label>
                                    <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">
                                        {slots.map((slot) => (
                                            <Button
                                                key={slot.time}
                                                type="button"
                                                size="sm"
                                                disabled={slot.remaining_capacity === 0}
                                                variant={form.data.reservation_time === slot.time ? 'default' : 'outline'}
                                                className={
                                                    form.data.reservation_time === slot.time
                                                        ? 'bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]'
                                                        : ''
                                                }
                                                onClick={() => form.setData('reservation_time', slot.time)}
                                            >
                                                {slot.time} ({slot.remaining_capacity})
                                            </Button>
                                        ))}
                                    </div>
                                    <InputError message={form.errors.reservation_time} />
                                </div>
                            )}

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="guest_count">Number of Guests</Label>
                                    <Input
                                        id="guest_count"
                                        type="number"
                                        min={1}
                                        value={form.data.guest_count}
                                        onChange={(e) => form.setData('guest_count', e.target.value)}
                                        required
                                    />
                                    <InputError message={form.errors.guest_count} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="customer_name">Full Name</Label>
                                    <Input
                                        id="customer_name"
                                        value={form.data.customer_name}
                                        onChange={(e) => form.setData('customer_name', e.target.value)}
                                        required
                                    />
                                    <InputError message={form.errors.customer_name} />
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="customer_phone">Phone Number</Label>
                                    <Input
                                        id="customer_phone"
                                        value={form.data.customer_phone}
                                        onChange={(e) => form.setData('customer_phone', e.target.value)}
                                        required
                                    />
                                    <InputError message={form.errors.customer_phone} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="customer_email">Email (Optional)</Label>
                                    <Input
                                        id="customer_email"
                                        type="email"
                                        value={form.data.customer_email}
                                        onChange={(e) => form.setData('customer_email', e.target.value)}
                                    />
                                    <InputError message={form.errors.customer_email} />
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="special_requests">Special Requests (Optional)</Label>
                                <Input
                                    id="special_requests"
                                    value={form.data.special_requests}
                                    onChange={(e) => form.setData('special_requests', e.target.value)}
                                    placeholder="Birthday table, window seat, dietary note..."
                                />
                            </div>

                            <Button
                                type="submit"
                                disabled={form.processing || slotState !== 'ready' || !form.data.reservation_time}
                                className="w-full bg-[var(--brand-primary)] text-[var(--brand-primary-foreground)]"
                            >
                                {form.processing ? 'Submitting...' : 'Request Reservation'}
                            </Button>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}
