<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\RatePlan;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\AvailabilityService;
use App\Services\PricingService;
use App\Services\RoomLimitGuard;
use App\Support\BranchTime;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoomTypeController extends Controller
{
    use Concerns\EnsuresBranchAccess;

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $branchId = (int) $user->branch_id;
        $branch = Branch::query()->find($branchId);

        $roomTypes = RoomType::forBranch($branchId)
            ->withCount('rooms')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $today = $branch !== null ? BranchTime::today($branch) : now()->toDateString();
        $tomorrow = Carbon::parse($today)->addDay()->toDateString();

        $availableByType = [];
        $effectiveRates = [];

        if ($branch !== null) {
            $availabilityService = new AvailabilityService;

            foreach ($roomTypes as $type) {
                $availability = $availabilityService->quote($branch, $type, $today, $tomorrow);
                $availableByType[$type->id] = (int) ($availability['sellable_per_night'][$today] ?? 0);
            }

            $pricingService = (new PricingService)->forBranch($branch);

            foreach ($roomTypes as $type) {
                $effectiveRates[$type->id] = $pricingService->getEffectiveRate($type, $today);
            }
        }

        $ratePlans = RatePlan::forBranch($branchId)
            ->active()
            ->with('roomType')
            ->get();

        $roomTypes = $roomTypes
            ->map(fn (RoomType $type): array => [
                'id' => $type->id,
                'name' => $type->name,
                'code' => $type->code,
                'slug' => $type->slug,
                'public_url' => $type->public_url,
                'description' => $type->description,
                'base_rate' => $type->base_rate,
                'max_occupancy' => $type->max_occupancy,
                'max_adults' => $type->max_adults ?? $type->max_occupancy,
                'max_children' => $type->max_children ?? 0,
                'max_infants' => $type->max_infants ?? 0,
                'bed_count' => $type->bed_count,
                'bed_type' => $type->bed_type,
                'size_sqm' => $type->size_sqm,
                'view_type' => $type->view_type,
                'amenities' => array_values($type->amenities ?? []),
                'is_active' => $type->is_active,
                'is_public' => $type->is_public,
                'sort_order' => $type->sort_order,
                'rooms_count' => $type->rooms_count,
                'images' => array_values($type->images ?? []),
                'image_urls' => $type->image_urls,
                'available_count' => $availableByType[$type->id] ?? 0,
                'effective_rate' => $effectiveRates[$type->id] ?? $type->base_rate,
            ])
            ->values();

        $ratePlanPayloads = $ratePlans->map(fn (RatePlan $plan): array => [
            'id' => $plan->id,
            'name' => $plan->name,
            'code' => $plan->code,
            'type' => $plan->type,
            'rate_multiplier' => $plan->rate_multiplier,
            'min_rate' => $plan->min_rate,
            'max_rate' => $plan->max_rate,
            'is_negotiable' => $plan->is_negotiable,
            'room_type_id' => $plan->room_type_id,
            'room_type_name' => $plan->roomType?->name,
        ])->values();

        $copySources = [];
        $copyTypes = [];

        if ($branch !== null) {
            $copyBranches = $user->branches()->get();

            if ($user->is_global_admin) {
                $copyBranches = Branch::query()->get();
            }

            $copyBranches = $copyBranches
                ->filter(fn (Branch $b): bool => $b->tenant_id === $branch->tenant_id && $b->id !== $branchId)
                ->values();

            $copySources = $copyBranches->map(fn (Branch $b): array => [
                'id' => $b->id,
                'name' => $b->name,
                'slug' => $b->slug,
            ])->values();

            if ($copyBranches->isNotEmpty()) {
                $copyTypes = RoomType::query()
                    ->whereIn('branch_id', $copyBranches->pluck('id'))
                    ->get()
                    ->map(fn (RoomType $type): array => [
                        'id' => $type->id,
                        'name' => $type->name,
                        'code' => $type->code,
                        'branch_id' => $type->branch_id,
                    ])->values();
            }
        }

        return Inertia::render('rooms/types/Index', [
            'roomTypes' => $roomTypes,
            'ratePlans' => $ratePlanPayloads,
            'today' => $today,
            'copySources' => $copySources,
            'copyTypes' => $copyTypes,
            'bedTypes' => RoomType::BED_TYPES,
            'viewTypes' => RoomType::VIEW_TYPES,
            'amenityOptions' => RoomType::DEFAULT_AMENITIES,
            'currency' => [
                'code' => $branch?->currency_code ?? 'NGN',
                'symbol' => $branch?->currency_symbol ?? '₦',
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $branchId = (int) $user->branch_id;

        $validated = $request->validate($this->rules($branchId));
        $type = RoomType::create($this->payload($validated, $branchId));

        return $this->flashSuccess("Room type {$type->name} created.");
    }

    public function update(Request $request, RoomType $roomType): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $this->ensureSameBranchAccess($roomType->branch_id, (int) $user->branch_id);

        $validated = $request->validate($this->rules($roomType->branch_id, $roomType->id));
        $roomType->update($this->payload($validated, $roomType->branch_id, $roomType));

        return $this->flashSuccess('Room type updated.');
    }

    public function bulkPrice(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $branchId = (int) $user->branch_id;

        $validated = $request->validate([
            'mode' => ['required', 'string', 'in:percent,fixed'],
            'value' => ['required', 'numeric', 'min:0'],
            'apply_to_all' => ['boolean'],
            'room_type_ids' => ['nullable', 'array'],
            'room_type_ids.*' => ['integer', Rule::exists('room_types', 'id')->where('branch_id', $branchId)],
        ]);

        $types = RoomType::forBranch($branchId)->get();

        if ($request->boolean('apply_to_all')) {
            $selected = $types;
        } else {
            $ids = $request->input('room_type_ids', []);
            $selected = $types->filter(fn (RoomType $type): bool => in_array($type->id, $ids, true));
        }

        if ($selected->isEmpty()) {
            throw ValidationException::withMessages([
                'room_type_ids' => 'Select at least one room type to update.',
            ]);
        }

        $mode = (string) $validated['mode'];
        $value = (float) $validated['value'];

        $updates = [];

        foreach ($selected as $type) {
            $newRate = $mode === 'percent'
                ? max(0, (int) round($type->base_rate * (1 + $value / 100)))
                : (int) round($value);

            $updates[] = ['id' => $type->id, 'base_rate' => $newRate];
        }

        DB::transaction(function () use ($updates): void {
            foreach ($updates as $update) {
                RoomType::whereKey($update['id'])->update(['base_rate' => $update['base_rate']]);
            }
        });

        return $this->flashSuccess('Updated '.count($updates).' room type(s).');
    }

    /**
     * Copy room types from another property of the same tenant.
     * Copies are created in the current property; copied rooms are
     * optional (pass room_number_prefix to keep source numbers).
     */
    public function copy(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $branchId = (int) $user->branch_id;
        $branch = Branch::query()->find($branchId);

        $validated = $request->validate([
            'source_branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'room_type_ids' => ['nullable', 'array'],
            'room_type_ids.*' => ['integer'],
            'copy_rooms' => ['boolean'],
            'room_number_prefix' => ['nullable', 'string', 'max:10'],
        ]);

        $sourceBranchId = (int) $validated['source_branch_id'];

        if ($sourceBranchId === $branchId) {
            throw ValidationException::withMessages([
                'source_branch_id' => 'Choose a different property to copy from.',
            ]);
        }

        $sourceBranch = Branch::query()->findOrFail($sourceBranchId);

        if ($branch === null || $sourceBranch->tenant_id !== $branch->tenant_id) {
            throw ValidationException::withMessages([
                'source_branch_id' => 'The source property must belong to the same tenant.',
            ]);
        }

        if (! $user->is_global_admin && ! $user->hasAccessToBranch($sourceBranch)) {
            abort(403, 'You do not have access to the source property.');
        }

        $ids = $request->input('room_type_ids', []);
        $selected = RoomType::forBranch($sourceBranchId)->whereIn('id', $ids)->get();

        if ($selected->isEmpty()) {
            throw ValidationException::withMessages([
                'room_type_ids' => 'Select at least one room type to copy.',
            ]);
        }

        $copyRooms = (bool) $request->boolean('copy_rooms');
        $prefix = (string) ($request->input('room_number_prefix') ?? '');

        $roomCount = $selected->sum(fn (RoomType $type): int => $copyRooms
            ? $type->rooms()->where('is_active', true)->count()
            : 0);

        app(RoomLimitGuard::class)->ensureWithinLimit($branchId, $roomCount, 'count');

        DB::transaction(function () use ($selected, $branchId, $copyRooms, $prefix): void {
            foreach ($selected as $sourceType) {
                $newType = RoomType::create($this->duplicateTypeAttributes($sourceType, $branchId));
                $this->copyRoomTypeImages($sourceType, $newType);

                if ($copyRooms) {
                    foreach ($sourceType->rooms()->where('is_active', true)->get() as $room) {
                        $number = $prefix.$room->number;
                        $suffix = 1;

                        while (Room::forBranch($branchId)->where('number', $number)->exists()) {
                            $number = $prefix.$room->number.'-'.$suffix;
                            $suffix++;
                        }

                        Room::create([
                            'branch_id' => $branchId,
                            'room_type_id' => $newType->id,
                            'number' => $number,
                            'floor' => $room->floor,
                            'wing' => $room->wing,
                            'is_accessible' => $room->is_accessible,
                            'is_smoking' => $room->is_smoking,
                            'status' => 'available',
                        ]);
                    }
                }
            }
        });

        return $this->flashSuccess('Copied '.count($selected).' room type(s) to this property.');
    }

    public function destroy(Request $request, RoomType $roomType): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $this->ensureSameBranchAccess($roomType->branch_id, (int) $user->branch_id);

        if ($roomType->rooms()->exists()) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => 'This room type still has rooms assigned. Move or delete those rooms first.',
            ]);
        }

        $hasReservations = Reservation::query()
            ->where('room_type_id', $roomType->id)
            ->whereIn('status', ['confirmed', 'reserved', 'checked_in'])
            ->exists();

        if ($hasReservations) {
            return back()->with('toast', [
                'type' => 'error',
                'message' => 'This room type has active reservations. Deactivate it instead of deleting.',
            ]);
        }

        $name = $roomType->name;
        $roomType->delete();

        return $this->flashSuccess("Room type {$name} deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(int $branchId, ?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'code' => [
                'nullable',
                'string',
                'max:20',
                'alpha_dash',
                Rule::unique('room_types', 'code')
                    ->where('branch_id', $branchId)
                    ->whereNull('deleted_at')
                    ->ignore($ignoreId),
            ],
            'slug' => [
                'nullable',
                'string',
                'max:120',
                'alpha_dash',
                Rule::unique('room_types', 'slug')
                    ->where('branch_id', $branchId)
                    ->whereNull('deleted_at')
                    ->ignore($ignoreId),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'base_rate' => ['required', 'integer', 'min:0'],
            'max_adults' => ['required', 'integer', 'min:1', 'max:20'],
            'max_children' => ['nullable', 'integer', 'min:0', 'max:10'],
            'max_infants' => ['nullable', 'integer', 'min:0', 'max:10'],
            'bed_count' => ['required', 'integer', 'min:1', 'max:10'],
            'bed_type' => ['required', 'string', Rule::in(RoomType::BED_TYPES)],
            'size_sqm' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'view_type' => ['nullable', 'string', Rule::in(RoomType::VIEW_TYPES)],
            'amenities' => ['nullable', 'array'],
            'amenities.*' => ['string', 'max:50'],
            'is_active' => ['boolean'],
            'is_public' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function payload(array $validated, int $branchId, ?RoomType $existing = null): array
    {
        $name = (string) $validated['name'];
        $adults = (int) $validated['max_adults'];
        $children = (int) ($validated['max_children'] ?? 0);
        $infants = (int) ($validated['max_infants'] ?? 0);

        return [
            'branch_id' => $branchId,
            'currency_code' => Branch::query()->whereKey($branchId)->value('currency_code'),
            'name' => $name,
            'code' => $this->resolveCode($validated['code'] ?? null, $name, $branchId, $existing),
            'slug' => $this->resolveSlug($validated['slug'] ?? null, $name, $branchId, $existing),
            'description' => $validated['description'] ?? null,
            'base_rate' => (int) $validated['base_rate'],
            'max_occupancy' => $adults + $children,
            'max_adults' => $adults,
            'max_children' => $children,
            'max_infants' => $infants,
            'bed_count' => (int) $validated['bed_count'],
            'bed_type' => $validated['bed_type'],
            'size_sqm' => $validated['size_sqm'] ?? null,
            'view_type' => $validated['view_type'] ?? null,
            'amenities' => array_values($validated['amenities'] ?? []),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'is_public' => (bool) ($validated['is_public'] ?? true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];
    }

    private function resolveCode(?string $code, string $name, int $branchId, ?RoomType $existing): string
    {
        $candidate = $code !== null && trim($code) !== ''
            ? Str::upper(Str::slug($code, '_'))
            : Str::upper(Str::slug($name, '_'));

        $candidate = Str::limit($candidate, 20, '');

        if ($candidate === '') {
            $candidate = 'ROOM';
        }

        $base = $candidate;
        $suffix = 2;
        $ignoreId = $existing?->id;

        while (
            RoomType::query()
                ->where('branch_id', $branchId)
                ->where('code', $candidate)
                ->whereNull('deleted_at')
                ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $suffixText = '-'.$suffix;
            $candidate = Str::limit($base, 20 - strlen($suffixText), '').$suffixText;
            $suffix++;

            if ($suffix > 999) {
                throw ValidationException::withMessages([
                    'code' => 'Could not generate a unique room type code. Please provide one.',
                ]);
            }
        }

        return $candidate;
    }

    private function resolveSlug(?string $slug, string $name, int $branchId, ?RoomType $existing): string
    {
        $candidate = trim((string) ($slug ?? ''));

        if ($candidate === '') {
            $candidate = (string) ($existing?->slug ?? $this->slugFromName($name));
        }

        $base = Str::limit($candidate, 120, '');

        if ($base === '') {
            $base = 'room';
        }

        $suffix = 2;
        $ignoreId = $existing?->id;

        while (
            RoomType::query()
                ->where('branch_id', $branchId)
                ->where('slug', $base)
                ->whereNull('deleted_at')
                ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $suffixText = '-'.$suffix;
            $base = Str::limit($base, 120 - strlen($suffixText), '').$suffixText;
            $suffix++;

            if ($suffix > 999) {
                throw ValidationException::withMessages([
                    'slug' => 'Could not generate a unique room type slug. Please provide one.',
                ]);
            }
        }

        return $base;
    }

    private function slugFromName(string $name): string
    {
        $slug = Str::slug($name);

        return $slug !== '' ? $slug : 'room';
    }

    /**
     * Build the attributes for a copy of $source, re-resolving code and
     * slug so they stay unique within the target branch.
     *
     * @return array<string, mixed>
     */
    private function duplicateTypeAttributes(RoomType $source, int $branchId): array
    {
        $branch = Branch::query()->findOrFail($branchId);

        return [
            'branch_id' => $branchId,
            'currency_code' => $branch->currency_code,
            'name' => $source->name,
            'code' => $this->resolveCode($source->code, $source->name, $branchId, null),
            'slug' => $this->resolveSlug($source->slug, $source->name, $branchId, null),
            'description' => $source->description,
            'base_rate' => $source->base_rate,
            'max_occupancy' => $source->max_occupancy,
            'max_adults' => $source->max_adults ?? $source->max_occupancy,
            'max_children' => $source->max_children ?? 0,
            'max_infants' => $source->max_infants ?? 0,
            'bed_count' => $source->bed_count,
            'bed_type' => $source->bed_type,
            'size_sqm' => $source->size_sqm,
            'view_type' => $source->view_type,
            'amenities' => $source->amenities ?? [],
            'is_active' => $source->is_active,
            'is_public' => false,
            'sort_order' => $source->sort_order,
        ];
    }

    /**
     * Copy the source type's stored images to the new type.
     */
    private function copyRoomTypeImages(RoomType $source, RoomType $target): void
    {
        if (empty($source->images)) {
            return;
        }

        $paths = [];

        foreach ($source->images as $path) {
            if (! is_string($path) || $path === '' || ! Storage::disk('public')->exists($path)) {
                continue;
            }

            $newPath = $target->id.'-'.basename($path);
            Storage::disk('public')->copy($path, $newPath);
            $paths[] = $newPath;
        }

        if ($paths !== []) {
            $target->update(['images' => array_values(array_unique($paths))]);
        }
    }
}
