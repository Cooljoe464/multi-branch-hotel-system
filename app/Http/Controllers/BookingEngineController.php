<?php

namespace App\Http\Controllers;

use App\Exceptions\AvailabilityException;
use App\Models\Branch;
use App\Models\Guest;
use App\Models\HotspotTier;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\AvailabilityService;
use App\Services\FolioService;
use App\Services\GuestDedupService;
use App\Services\HotspotService;
use App\Services\Marketing\MarketingContentService;
use App\Services\PaymentService;
use App\Services\PricingService;
use App\Support\BranchTime;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BookingEngineController extends Controller
{
    public function index(Request $request): Response
    {
        $prefill = $this->resolvePrefill($request);

        $branches = Branch::active()
            ->with('roomTypes')
            ->get()
            ->each(function (Branch $branch) {
                $branch->setRelation(
                    'roomTypes',
                    $branch->roomTypes->where('is_active', true)->where('is_public', true)
                );
            });

        return Inertia::render('booking/Index', [
            'branches' => $branches,
            'defaultLocale' => Branch::active()->primary()->value('locale') ?? Branch::active()->value('locale') ?? 'en',
            'prefill' => $prefill,
        ]);
    }

    /**
     * Read the ?branch_id=&room_type_id=&check_in=&check_out=&adults=&children=
     * query string so the booking wizard can start with those values.
     *
     * @return array{branch_id?: int, room_type_id?: int, check_in?: string, check_out?: string, adults?: int, children?: int}
     */
    private function resolvePrefill(Request $request): array
    {
        $prefill = [];

        $branchId = $request->input('branch_id');
        if (is_numeric($branchId) && (int) $branchId > 0) {
            $branch = Branch::query()->find((int) $branchId);

            if ($branch === null) {
                abort(404, 'Unknown branch.');
            }

            $prefill['branch_id'] = $branch->id;

            $roomTypeId = $request->input('room_type_id');
            if (is_numeric($roomTypeId) && (int) $roomTypeId > 0) {
                if (! $branch->roomTypes()->whereKey((int) $roomTypeId)->exists()) {
                    abort(404, 'Unknown room type.');
                }

                $prefill['room_type_id'] = (int) $roomTypeId;
            }
        }

        foreach (['check_in', 'check_out'] as $key) {
            $value = $request->input($key);

            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                $prefill[$key] = $value;
            }
        }

        $adults = $request->input('adults');
        if (is_numeric($adults) && (int) $adults >= 1) {
            $prefill['adults'] = (int) $adults;
        }

        $children = $request->input('children');
        if (is_numeric($children) && (int) $children >= 0) {
            $prefill['children'] = (int) $children;
        }

        return $prefill;
    }

    /**
     * Public per-property room type page: /book/{branch-slug}/{room-type-slug}.
     * Only active, publicly visible types are addressable.
     */
    public function showRoomType(Request $request, string $branch, string $room_type): Response
    {
        $branchModel = Branch::query()->where('slug', $branch)->first();

        abort_unless($branchModel !== null, 404);

        $roomType = RoomType::query()
            ->where('branch_id', $branchModel->id)
            ->where('slug', $room_type)
            ->first();

        abort_unless($roomType !== null && $roomType->is_active && $roomType->is_public, 404);

        $today = BranchTime::today($branchModel);
        $tomorrow = Carbon::parse($today)->addDay()->toDateString();

        $availability = (new AvailabilityService)->quote($branchModel, $roomType, $today, $tomorrow);
        $sellable = (int) ($availability['sellable_per_night'][$today] ?? 0);

        $pricingService = (new PricingService)->forBranch($branchModel);
        $effectiveRate = $pricingService->getEffectiveRate($roomType, $today);

        $seo = (new MarketingContentService)->seo([
            'title' => $roomType->name,
            'description' => $roomType->description ?: 'A room at '.$branchModel->name.'.',
            'type' => 'hotel-room',
            'json_ld' => $this->roomTypeJsonLd($branchModel, $roomType),
        ]);

        return Inertia::render('booking/RoomType', [
            'branch' => $branchModel,
            'roomType' => $roomType,
            'available' => $sellable > 0,
            'available_count' => $sellable,
            'effective_rate' => $effectiveRate,
            'seo' => $seo,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function roomTypeJsonLd(Branch $branch, RoomType $roomType): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'HotelRoom',
            'name' => $roomType->name,
            'description' => $roomType->description ?: 'A room at '.$branch->name.'.',
            'url' => route('booking.room-type', [
                'branch' => $branch->slug,
                'room_type' => (string) $roomType->slug,
            ]),
            'image' => $roomType->image_urls[0] ?? null,
            'hotelProperty' => [
                '@type' => 'Hotel',
                'name' => $branch->name,
            ],
        ];
    }

    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'check_in' => 'required|date|after_or_equal:today',
            'check_out' => 'required|date|after:check_in',
            'adults' => 'required|integer|min:1|max:10',
            'children' => 'required|integer|min:0|max:10',
        ]);

        $checkIn = $request->string('check_in')->value();
        $checkOut = $request->string('check_out')->value();
        $branchId = $request->integer('branch_id');
        $adults = $request->integer('adults');
        $children = $request->integer('children');

        $branch = Branch::findOrFail($branchId);
        $pricingService = (new PricingService)->forBranch($branch);

        $roomTypes = $pricingService->getAvailableRoomTypesForSearch(
            $branchId,
            $checkIn,
            $checkOut,
            $adults + $children
        );

        $nights = Carbon::parse($checkIn)->diffInDays($checkOut);

        return response()->json([
            'room_types' => $roomTypes->values(),
            'nights' => $nights,
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'hotspot_tiers' => HotspotTier::forBranch($branchId)->active()->orderBy('price_minor')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $branchIdForValidation = $request->integer('branch_id');

        $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'room_type_id' => [
                'required_without:rooms',
                Rule::exists('room_types', 'id')->where('branch_id', $branchIdForValidation),
            ],
            'rooms' => 'nullable|array|min:1',
            'rooms.*.room_type_id' => [
                'required',
                Rule::exists('room_types', 'id')->where('branch_id', $branchIdForValidation),
            ],
            'rooms.*.adults' => 'nullable|integer|min:1|max:10',
            'rooms.*.children' => 'nullable|integer|min:0|max:10',
            'rooms.*.guest_name' => 'nullable|string|max:255',
            'check_in' => 'required|date|after_or_equal:today',
            'check_out' => 'required|date|after:check_in',
            'adults' => 'nullable|integer|min:1|max:10',
            'children' => 'nullable|integer|min:0|max:10',
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:50',
            'special_requests' => 'nullable|array',
            'payment_method' => 'nullable|string',
            'payment_gateway' => 'nullable|string|in:paystack,flutterwave',
            'hotspot_tier_id' => [
                'nullable',
                'integer',
                Rule::exists('hotspot_tiers', 'id')->where('branch_id', $branchIdForValidation),
            ],
        ]);

        $branchId = $request->integer('branch_id');
        $checkIn = $request->string('check_in')->value();
        $checkOut = $request->string('check_out')->value();
        $defaultAdults = $request->integer('adults', 1);
        $defaultChildren = $request->integer('children', 0);
        $email = $request->string('email')->value();
        $firstName = $request->string('first_name')->value();
        $lastName = $request->string('last_name')->value();
        $phone = $request->string('phone')->value();
        $specialRequests = $request->input('special_requests');
        $hotspotTierId = $request->filled('hotspot_tier_id') ? $request->integer('hotspot_tier_id') : null;
        $paymentGateway = $request->filled('payment_gateway') ? $request->string('payment_gateway')->value() : null;

        $branch = Branch::findOrFail($branchId);

        /** @var list<array{room_type_id: int, adults: int, children: int, guest_name: string}> $requestedRooms */
        $requestedRooms = [];
        if ($request->has('rooms') && is_array($request->input('rooms'))) {
            foreach ($request->input('rooms') as $item) {
                $requestedRooms[] = [
                    'room_type_id' => (int) $item['room_type_id'],
                    'adults' => isset($item['adults']) ? (int) $item['adults'] : $defaultAdults,
                    'children' => isset($item['children']) ? (int) $item['children'] : $defaultChildren,
                    'guest_name' => ! empty($item['guest_name']) ? (string) $item['guest_name'] : "{$firstName} {$lastName}",
                ];
            }
        } else {
            $requestedRooms[] = [
                'room_type_id' => $request->integer('room_type_id'),
                'adults' => $defaultAdults,
                'children' => $defaultChildren,
                'guest_name' => "{$firstName} {$lastName}",
            ];
        }

        $pricingService = (new PricingService)->forBranch($branch);

        // Pre-validate MLOS / CTA and availability for all requested rooms
        $roomTypeDemand = [];
        foreach ($requestedRooms as $req) {
            $rtId = $req['room_type_id'];
            $roomTypeDemand[$rtId] = ($roomTypeDemand[$rtId] ?? 0) + 1;
            $roomType = RoomType::query()->where('branch_id', $branch->id)->findOrFail($rtId);
            $pricing = $pricingService->calculateTotal(
                $roomType,
                Carbon::parse($checkIn),
                Carbon::parse($checkOut)
            );

            if ($pricing['cta_violated']) {
                return back()->withErrors(['check_in' => 'Check-in is closed for this date.']);
            }

            if (! $pricing['mlos_met']) {
                return back()->withErrors(['check_out' => 'Minimum length of stay is '.$pricing['mlos'].' nights.']);
            }
        }

        foreach ($roomTypeDemand as $rtId => $countNeeded) {
            $roomType = RoomType::query()->where('branch_id', $branch->id)->findOrFail($rtId);
            $hasOverlap = Reservation::where('branch_id', $branch->id)
                ->where('room_type_id', $roomType->id)
                ->whereIn('status', ['confirmed', 'reserved', 'checked_in'])
                ->where('check_in_date', '<', $checkOut)
                ->where('check_out_date', '>', $checkIn)
                ->count();

            $totalRooms = $roomType->rooms()->where('is_active', true)->count();
            if (($hasOverlap + $countNeeded) > $totalRooms) {
                return back()->withErrors(['room_type_id' => 'Insufficient rooms of type "'.$roomType->name.'" available for the selected dates.']);
            }
        }

        return DB::transaction(function () use (
            $branch,
            $requestedRooms,
            $pricingService,
            $checkIn,
            $checkOut,
            $email,
            $firstName,
            $lastName,
            $phone,
            $specialRequests,
            $hotspotTierId,
            $paymentGateway
        ) {
            // Silent reject: no reason leaks to the public engine.
            try {
                (new GuestDedupService)->assertRentable($branch, null, $email);
            } catch (AvailabilityException) {
                return back()->withErrors(['email' => 'Unable to complete this booking. Please contact the property directly.']);
            }

            $guest = Guest::firstOrCreateForTenant(
                $branch->tenant_id,
                $email,
                [
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'phone' => $phone,
                    'currency_code' => $branch->currency_code,
                    'preferred_currency' => $branch->currency_code,
                ]
            );

            /** @var list<Reservation> $createdReservations */
            $createdReservations = [];
            $totalBookingAmount = 0;

            foreach ($requestedRooms as $index => $req) {
                $roomType = RoomType::findOrFail($req['room_type_id']);
                $pricing = $pricingService->calculateTotal(
                    $roomType,
                    Carbon::parse($checkIn),
                    Carbon::parse($checkOut)
                );

                $totalBookingAmount += $pricing['total'];

                $reservation = Reservation::create([
                    'branch_id' => $branch->id,
                    'currency_code' => $branch->currency_code,
                    'room_type_id' => $roomType->id,
                    'guest_id' => $guest->id,
                    'status' => 'confirmed',
                    'source' => 'direct',
                    'guest_name' => $req['guest_name'] ?: $guest->full_name,
                    'guest_email' => $guest->email,
                    'guest_phone' => $guest->phone,
                    'adults' => $req['adults'],
                    'children' => $req['children'],
                    'check_in_date' => $checkIn,
                    'check_out_date' => $checkOut,
                    'room_rate' => $pricing['per_night'][0]['rate'] ?? $roomType->base_rate,
                    'total_amount' => $pricing['total'],
                    'amount_paid' => 0,
                    'payment_status' => 'pending',
                    'special_requests' => $specialRequests,
                ]);

                if ($index === 0 && $hotspotTierId) {
                    try {
                        (new HotspotService)->attachReservation($reservation->fresh() ?? $reservation, $hotspotTierId);
                    } catch (AvailabilityException $e) {
                        return back()->withErrors(['hotspot_tier_id' => $e->getMessage()]);
                    }
                }

                $createdReservations[] = $reservation;
            }

            $primaryReservation = $createdReservations[0];

            $paymentInfo = null;
            if ($paymentGateway && in_array($paymentGateway, ['paystack', 'flutterwave'])) {
                try {
                    $folio = (new FolioService)->createFolio(
                        $branch->id,
                        $primaryReservation->id,
                        null,
                        "Booking: {$primaryReservation->confirmation_number}"
                    );

                    $callbackUrl = route('guest.payment.callback', [
                        'confirmationNumber' => $primaryReservation->confirmation_number,
                    ]);

                    $paymentService = (new PaymentService)->forBranch($branch);
                    $paymentData = $paymentService->initializePayment(
                        $folio,
                        $totalBookingAmount,
                        $email,
                        $callbackUrl,
                        [
                            'reservation_id' => $primaryReservation->id,
                            'gateway' => $paymentGateway,
                            'multi_room_count' => count($createdReservations),
                        ]
                    );

                    $paymentInfo = [
                        'gateway' => $paymentGateway,
                        'authorization_url' => $paymentData['authorization_url'],
                        'reference' => $paymentData['reference'],
                        'access_code' => $paymentData['access_code'] ?? null,
                    ];
                } catch (\Throwable $e) {
                    // Graceful fallback: reservation stands, customer pays at check-in or retries
                }
            }

            return response()->json([
                'reservation' => $primaryReservation->load(['branch', 'roomType', 'guest']),
                'reservations' => collect($createdReservations)->map(fn (Reservation $r) => $r->load(['branch', 'roomType', 'guest'])),
                'payment' => $paymentInfo,
                'message' => 'Reservation created successfully. Confirmation: '.$primaryReservation->confirmation_number,
            ], 201);
        });
    }

    public function availability(Request $request): JsonResponse
    {
        $request->validate([
            'branch_id' => 'required|exists:branches,id',
            'check_in' => 'required|date',
            'check_out' => 'required|date|after:check_in',
        ]);

        $checkIn = $request->string('check_in')->value();
        $checkOut = $request->string('check_out')->value();
        $branchId = $request->integer('branch_id');

        $bookedRoomIds = Reservation::where('branch_id', $branchId)
            ->whereIn('status', ['confirmed', 'reserved', 'checked_in'])
            ->where('check_in_date', '<', $checkOut)
            ->where('check_out_date', '>', $checkIn)
            ->whereNotNull('room_id')
            ->pluck('room_id');

        $availableRooms = Room::where('branch_id', $branchId)
            ->where('is_active', true)
            ->where('status', '!=', 'out_of_order')
            ->whereNotIn('id', $bookedRoomIds)
            ->with('roomType')
            ->get();

        return response()->json([
            'available_rooms' => $availableRooms,
            'count' => $availableRooms->count(),
        ]);
    }
}
