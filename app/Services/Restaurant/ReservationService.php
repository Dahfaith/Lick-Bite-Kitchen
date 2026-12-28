<?php

namespace App\Services\Restaurant;

use App\Enums\BusinessCode;
use App\Enums\ReservationStatus;
use App\Models\Branch;
use App\Models\Business;
use App\Models\BusinessBranch;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReservationService
{
    /**
     * Resolve effective reservation configuration for a branch from Filament-managed records.
     * Never invents operating hours, slot intervals, or capacities.
     *
     * @return array{configured: bool, operating_hours: array<string, mixed>|null, slot_minutes: int|null, capacity: int|null}
     */
    public function branchConfig(Branch $branch): array
    {
        $kitchenId = Business::query()
            ->where('code', BusinessCode::LickAndBite->value)
            ->value('id');

        $pivot = $kitchenId !== null
            ? BusinessBranch::query()
                ->where('business_id', $kitchenId)
                ->where('branch_id', $branch->id)
                ->first()
            : null;

        /** @var array<string, mixed>|null $hours */
        $hours = ($pivot !== null && $pivot->operating_hours_override !== null)
            ? $pivot->operating_hours_override
            : $branch->operating_hours;
        $slotMinutes = $pivot?->reservation_slot_minutes;
        $capacity = $pivot?->reservation_capacity;

        $configured = is_array($hours)
            && count($hours) > 0
            && is_int($slotMinutes) && $slotMinutes > 0
            && is_int($capacity) && $capacity > 0;

        return [
            'configured' => $configured,
            'operating_hours' => $hours,
            'slot_minutes' => $slotMinutes,
            'capacity' => $capacity,
        ];
    }

    /**
     * Generate bookable time slots and remaining capacity for a branch on a given date.
     *
     * @return array{configured: bool, closed: bool, slots: list<array{time: string, remaining_capacity: int}>}
     */
    public function availableSlots(Branch $branch, string $date): array
    {
        $config = $this->branchConfig($branch);

        if (! $config['configured']) {
            return ['configured' => false, 'closed' => false, 'slots' => []];
        }

        $carbonDate = Carbon::parse($date)->startOfDay();
        $dayKey = strtolower($carbonDate->format('l')); // monday..sunday
        $daySchedule = $config['operating_hours'][$dayKey] ?? null;

        if (! is_array($daySchedule) || empty($daySchedule['open']) || empty($daySchedule['close']) || ! empty($daySchedule['closed'])) {
            return ['configured' => true, 'closed' => true, 'slots' => []];
        }

        $slotMinutes = (int) $config['slot_minutes'];
        $capacity = (int) $config['capacity'];

        $openTime = Carbon::parse($carbonDate->toDateString().' '.$daySchedule['open']);
        $closeTime = Carbon::parse($carbonDate->toDateString().' '.$daySchedule['close']);

        if ($closeTime->lessThanOrEqualTo($openTime)) {
            return ['configured' => true, 'closed' => true, 'slots' => []];
        }

        /** @var array<string, int> $bookedByTime */
        $bookedByTime = Reservation::query()
            ->where('branch_id', $branch->id)
            ->whereDate('reservation_date', $carbonDate->toDateString())
            ->whereIn('status', ReservationStatus::capacityOccupyingValues())
            ->selectRaw('reservation_time, SUM(guest_count) as total_guests')
            ->groupBy('reservation_time')
            ->pluck('total_guests', 'reservation_time')
            ->map(fn ($v): int => (int) $v)
            ->all();

        $slots = [];
        $cursor = $openTime->copy();
        $now = now();

        while ($cursor->copy()->addMinutes($slotMinutes)->lessThanOrEqualTo($closeTime)) {
            $timeKey = $cursor->format('H:i:s');
            $displayTime = $cursor->format('H:i');

            if (! $carbonDate->isToday() || $cursor->isFuture()) {
                $booked = $bookedByTime[$timeKey] ?? 0;
                $remaining = max(0, $capacity - $booked);
                $slots[] = [
                    'time' => $displayTime,
                    'remaining_capacity' => $remaining,
                ];
            }

            $cursor->addMinutes($slotMinutes);
        }

        return ['configured' => true, 'closed' => false, 'slots' => $slots];
    }

    /**
     * Create a dine-in reservation (online customer or staff walk-in) inside a row-locked transaction
     * so concurrent bookings cannot exceed branch guest capacity.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Branch $branch, array $data, ?User $user = null, bool $isWalkIn = false): Reservation
    {
        return DB::transaction(function () use ($branch, $data, $user, $isWalkIn): Reservation {
            $kitchenId = Business::query()
                ->where('code', BusinessCode::LickAndBite->value)
                ->value('id');

            // Lock the branch's business_branch row to serialize concurrent capacity checks
            $pivot = BusinessBranch::query()
                ->where('business_id', $kitchenId)
                ->where('branch_id', $branch->id)
                ->lockForUpdate()
                ->first();

            $config = $this->branchConfig($branch);

            if (! $config['configured']) {
                throw ValidationException::withMessages([
                    'branch_id' => "Reservations are not yet configured for the {$branch->name} branch.",
                ]);
            }

            $dateString = Carbon::parse((string) $data['reservation_date'])->toDateString();
            $timeNormalized = Carbon::parse((string) $data['reservation_time'])->format('H:i');
            $timeDb = $timeNormalized.':00';
            $guestCount = (int) $data['guest_count'];

            $requestedDateTime = Carbon::parse("{$dateString} {$timeNormalized}");

            if (! $isWalkIn && $requestedDateTime->isPast()) {
                throw ValidationException::withMessages([
                    'reservation_date' => 'Reservation date and time must be in the future.',
                ]);
            }

            $dayKey = strtolower($requestedDateTime->format('l'));
            $daySchedule = $config['operating_hours'][$dayKey] ?? null;

            if (! is_array($daySchedule) || empty($daySchedule['open']) || empty($daySchedule['close']) || ! empty($daySchedule['closed'])) {
                throw ValidationException::withMessages([
                    'reservation_date' => "The {$branch->name} branch is closed on the selected day.",
                ]);
            }

            $openTime = Carbon::parse("{$dateString} {$daySchedule['open']}");
            $closeTime = Carbon::parse("{$dateString} {$daySchedule['close']}");
            $slotMinutes = (int) $config['slot_minutes'];
            $capacity = (int) $config['capacity'];

            if ($requestedDateTime->lt($openTime) || $requestedDateTime->copy()->addMinutes($slotMinutes)->gt($closeTime)) {
                throw ValidationException::withMessages([
                    'reservation_time' => "Selected time is outside {$branch->name} operating hours.",
                ]);
            }

            if (! $isWalkIn && ((int) $openTime->diffInMinutes($requestedDateTime) % $slotMinutes) !== 0) {
                throw ValidationException::withMessages([
                    'reservation_time' => "Reservation times must align to {$slotMinutes}-minute intervals.",
                ]);
            }

            $existingGuests = (int) Reservation::query()
                ->where('branch_id', $branch->id)
                ->whereDate('reservation_date', $dateString)
                ->where('reservation_time', $timeDb)
                ->whereIn('status', ReservationStatus::capacityOccupyingValues())
                ->sum('guest_count');

            if (($existingGuests + $guestCount) > $capacity) {
                $remaining = max(0, $capacity - $existingGuests);

                throw ValidationException::withMessages([
                    'guest_count' => $remaining > 0
                        ? "Only {$remaining} seat(s) remaining for {$timeNormalized} at {$branch->name}."
                        : "The {$timeNormalized} slot at {$branch->name} is fully booked.",
                ]);
            }

            $status = $isWalkIn ? ReservationStatus::Seated : ReservationStatus::Pending;

            return Reservation::query()->create([
                'reference' => 'RSV-'.strtoupper(substr($branch->slug, 0, 3)).'-'.strtoupper(Str::random(6)),
                'branch_id' => $branch->id,
                'user_id' => $isWalkIn ? null : $user?->id,
                'customer_name' => (string) $data['customer_name'],
                'customer_phone' => (string) $data['customer_phone'],
                'customer_email' => $data['customer_email'] ?? null,
                'reservation_date' => $dateString,
                'reservation_time' => $timeDb,
                'guest_count' => $guestCount,
                'is_walk_in' => $isWalkIn,
                'status' => $status,
                'special_requests' => $data['special_requests'] ?? null,
                'confirmed_by' => $isWalkIn ? $user?->id : null,
                'confirmed_at' => $isWalkIn ? now() : null,
                'notes' => $data['notes'] ?? null,
            ]);
        });
    }

    public function updateStatus(Reservation $reservation, ReservationStatus $status, User $actor, ?string $reason = null): Reservation
    {
        $updates = [
            'status' => $status,
        ];

        if ($status === ReservationStatus::Confirmed && $reservation->confirmed_at === null) {
            $updates['confirmed_by'] = $actor->id;
            $updates['confirmed_at'] = now();
        }

        if (in_array($status, [ReservationStatus::Rejected, ReservationStatus::Cancelled], true) && $reason !== null) {
            $updates['cancellation_reason'] = $reason;
        }

        $reservation->update($updates);

        return $reservation->fresh() ?? $reservation;
    }
}
