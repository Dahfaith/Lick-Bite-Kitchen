<?php

namespace App\Http\Controllers\Kitchen;

use App\Enums\BusinessCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Kitchen\StoreReservationRequest;
use App\Models\Branch;
use App\Models\Business;
use App\Services\Restaurant\ReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReservationController extends Controller
{
    public function __construct(private readonly ReservationService $reservationService) {}

    public function create(Request $request): Response
    {
        $business = Business::query()->where('code', BusinessCode::LickAndBite->value)->firstOrFail();

        $branches = $business->branches()
            ->where('branches.is_active', true)
            ->wherePivot('is_active', true)
            ->orderBy('branches.name')
            ->get()
            ->map(function (Branch $branch): array {
                $config = $this->reservationService->branchConfig($branch);

                return [
                    'id' => $branch->id,
                    'name' => $branch->name,
                    'slug' => $branch->slug,
                    'city' => $branch->city,
                    'reservations_configured' => $config['configured'],
                    'slot_minutes' => $config['slot_minutes'],
                    'capacity' => $config['capacity'],
                ];
            })
            ->values()
            ->all();

        return Inertia::render('kitchen/reserve', [
            'branches' => $branches,
            'confirmedReservation' => $request->session()->get('confirmed_reservation'),
        ]);
    }

    public function slots(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'date' => ['required', 'date', 'after_or_equal:today'],
        ]);

        $branch = Branch::query()->whereKey($validated['branch_id'])->where('is_active', true)->firstOrFail();

        return response()->json(
            $this->reservationService->availableSlots($branch, (string) $validated['date']),
        );
    }

    public function store(StoreReservationRequest $request): RedirectResponse
    {
        $branch = Branch::query()->whereKey($request->integer('branch_id'))->where('is_active', true)->firstOrFail();

        $reservation = $this->reservationService->create($branch, $request->validated(), $request->user(), isWalkIn: false);

        return back()->with('confirmed_reservation', [
            'reference' => $reservation->reference,
            'branch' => $branch->name,
            'date' => $reservation->reservation_date->toDateString(),
            'time' => substr((string) $reservation->reservation_time, 0, 5),
            'guest_count' => $reservation->guest_count,
            'status' => $reservation->status->label(),
        ]);
    }
}
