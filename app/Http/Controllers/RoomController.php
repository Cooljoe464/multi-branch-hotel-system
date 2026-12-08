<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Models\RoomType;
use App\Services\RoomLimitGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    use Concerns\EnsuresBranchAccess;

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $branchId = (int) $user->branch_id;

        $rooms = Room::forBranch($branchId)
            ->with(['roomType'])
            ->when($request->filled('status'), fn ($q) => $q->forStatus($request->string('status')->value()))
            ->when($request->filled('floor'), fn ($q) => $q->forFloor($request->string('floor')->value()))
            ->orderBy('floor')
            ->orderBy('number')
            ->paginate(25)
            ->withQueryString();

        $roomTypes = RoomType::forBranch($branchId)->active()->get()
            ->map(fn (RoomType $roomType): array => [
                'id' => $roomType->id,
                'name' => $roomType->name,
                'code' => $roomType->code,
                'base_rate' => $roomType->base_rate,
                'images' => array_values($roomType->images ?? []),
                'image_urls' => $roomType->image_urls,
            ])
            ->values();

        $floors = Room::forBranch($branchId)
            ->whereNotNull('floor')
            ->distinct()
            ->pluck('floor')
            ->sort()
            ->values();

        return Inertia::render('rooms/Index', [
            'rooms' => $rooms,
            'roomTypes' => $roomTypes,
            'floors' => $floors,
            'filters' => $request->only(['status', 'floor']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'room_type_id' => 'required|exists:room_types,id',
            'number' => 'required|string|max:10',
            'floor' => 'nullable|string|max:10',
            'wing' => 'nullable|string|max:50',
            'is_accessible' => 'boolean',
            'is_smoking' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $user = $request->user();
        abort_unless($user !== null, 401);

        $roomType = RoomType::findOrFail($request->integer('room_type_id'));

        if ($roomType->branch_id !== (int) $user->branch_id && ! $user->is_global_admin) {
            abort(403, 'The selected room type does not belong to this property.');
        }

        app(RoomLimitGuard::class)->ensureWithinLimit((int) $user->branch_id);
        $room = Room::create([
            'branch_id' => $user->branch_id,
            'room_type_id' => $roomType->id,
            'number' => $request->string('number')->value(),
            'floor' => $request->string('floor')->value() ?: null,
            'wing' => $request->string('wing')->value() ?: null,
            'is_accessible' => $request->boolean('is_accessible'),
            'is_smoking' => $request->boolean('is_smoking'),
            'notes' => $request->string('notes')->value() ?: null,
            'status' => 'available',
            'is_active' => true,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Room '.$room->number.' created.']);

        return redirect()->route('rooms.index');
    }

    public function bulkStore(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $branchId = (int) $user->branch_id;

        $validated = $request->validate([
            'room_type_id' => [
                'required',
                'integer',
                Rule::exists('room_types', 'id')->where('branch_id', $branchId),
            ],
            'floor' => ['nullable', 'string', 'max:10'],
            'wing' => ['nullable', 'string', 'max:50'],
            'prefix' => ['nullable', 'string', 'max:10'],
            'start_number' => ['required', 'integer', 'min:1', 'max:9999'],
            'count' => ['required', 'integer', 'min:1', 'max:200'],
            'is_accessible' => ['boolean'],
            'is_smoking' => ['boolean'],
        ]);

        app(RoomLimitGuard::class)->ensureWithinLimit($branchId, (int) $validated['count'], 'count');

        $prefix = (string) ($validated['prefix'] ?? '');
        $start = (int) $validated['start_number'];
        $count = (int) $validated['count'];

        $numbers = [];

        for ($i = 0; $i < $count; $i++) {
            $numbers[] = $prefix.($start + $i);
        }

        $duplicate = Room::forBranch($branchId)
            ->whereIn('number', $numbers)
            ->value('number');

        if ($duplicate !== null) {
            throw ValidationException::withMessages([
                'start_number' => "Room number {$duplicate} already exists in this property.",
            ]);
        }

        DB::transaction(function () use ($numbers, $validated, $branchId): void {
            foreach ($numbers as $number) {
                Room::create([
                    'branch_id' => $branchId,
                    'room_type_id' => (int) $validated['room_type_id'],
                    'number' => $number,
                    'floor' => $validated['floor'] ?? null,
                    'wing' => $validated['wing'] ?? null,
                    'status' => 'available',
                    'is_accessible' => (bool) ($validated['is_accessible'] ?? false),
                    'is_smoking' => (bool) ($validated['is_smoking'] ?? false),
                    'is_active' => true,
                ]);
            }
        });

        return $this->flashSuccess("{$count} room(s) added to this property.");
    }

    public function update(Request $request, Room $room): RedirectResponse
    {
        $this->ensureBranchAccess($room->branch);

        $request->validate([
            'room_type_id' => 'sometimes|exists:room_types,id',
            'floor' => 'nullable|string|max:10',
            'wing' => 'nullable|string|max:50',
            'is_accessible' => 'boolean',
            'is_smoking' => 'boolean',
            'is_active' => 'boolean',
            'notes' => 'nullable|string',
        ]);

        $data = [];
        if ($request->has('room_type_id')) {
            $data['room_type_id'] = $request->integer('room_type_id');
        }
        if ($request->has('floor')) {
            $data['floor'] = $request->string('floor')->value() ?: null;
        }
        if ($request->has('wing')) {
            $data['wing'] = $request->string('wing')->value() ?: null;
        }
        if ($request->has('is_accessible')) {
            $data['is_accessible'] = $request->boolean('is_accessible');
        }
        if ($request->has('is_smoking')) {
            $data['is_smoking'] = $request->boolean('is_smoking');
        }
        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        }
        if ($request->has('notes')) {
            $data['notes'] = $request->string('notes')->value() ?: null;
        }

        $room->update($data);

        return $this->flashSuccess('Room '.$room->number.' updated.');
    }

    public function updateStatus(Request $request, Room $room): RedirectResponse
    {
        $this->ensureBranchAccess($room->branch);

        $request->validate([
            'status' => 'required|string|in:available,occupied,dirty,out_of_order',
            'version' => 'nullable|integer|min:1',
        ]);

        if ($request->has('version')) {
            $room->saveWithVersion(
                ['status' => $request->string('status')->value()],
                $request->integer('version'),
            );
        } else {
            $room->update(['status' => $request->string('status')->value()]);
        }

        return $this->flashSuccess('Room '.$room->number.' status updated.');
    }

    public function destroy(Room $room): RedirectResponse
    {
        $this->ensureBranchAccess($room->branch);

        $room->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Room deleted.']);

        return redirect()->route('rooms.index');
    }

    public function storeRoomTypeImages(Request $request, RoomType $roomType): RedirectResponse
    {
        $this->ensureSameBranchAccess($roomType->branch_id, (int) $request->user()?->branch_id);

        $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:10'],
            'images.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
        ]);

        $paths = array_values($roomType->images ?? []);

        /** @var array<int, UploadedFile> $files */
        $files = $request->file('images', []);

        foreach ($files as $file) {
            $paths[] = $file->store("room-types/{$roomType->id}", 'public');
        }

        $roomType->update(['images' => $paths]);

        return $this->flashSuccess('Property photos uploaded.');
    }

    public function destroyRoomTypeImage(Request $request, RoomType $roomType): RedirectResponse
    {
        $this->ensureSameBranchAccess($roomType->branch_id, (int) $request->user()?->branch_id);

        $request->validate([
            'path' => ['required', 'string', 'max:2048'],
        ]);

        $path = $request->string('path')->value();
        $paths = array_values($roomType->images ?? []);
        $index = array_search($path, $paths, true);

        if ($index !== false) {
            unset($paths[$index]);
            Storage::disk('public')->delete($path);
            $roomType->update(['images' => array_values($paths)]);
        }

        return $this->flashSuccess('Property photo removed.');
    }
}
