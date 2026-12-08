<?php

namespace App\Http\Controllers\Scim;

use App\Exceptions\AvailabilityException;
use App\Http\Controllers\Controller;
use App\Models\ApiConsumer;
use App\Models\User;
use App\Services\Scim\ScimService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * SCIM directory endpoints. A directory token reaches only the accounts it
 * provisioned onto its own consumer's branches; every other account answers
 * 404 so a directory cannot probe or take over users of other tenants.
 */
class ScimUserController extends Controller
{
    public function __construct(private readonly ScimService $scim) {}

    public function index(Request $request): JsonResponse
    {
        $users = $this->scim->listForBranches($this->branchIds($request));

        return response()->json([
            'schemas' => ['urn:ietf:params:scim:api:messages:2.0:error'],
            'totalResults' => $users->count(),
            'itemsPerPage' => $users->count(),
            'startIndex' => 1,
            'resources' => $users->map(fn (User $user): array => $this->scim->toResource($user))->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $branchIds = $this->branchIds($request);

        $request->validate([
            'schemas' => ['nullable', 'array'],
            'id' => ['required', 'string'],
            'userName' => ['required', 'string', 'email'],
            'name' => ['nullable', 'array'],
            'name.givenName' => ['nullable', 'string', 'max:128'],
            'name.familyName' => ['nullable', 'string', 'max:128'],
            'active' => ['nullable', 'boolean'],
        ]);

        try {
            $user = $this->scim->create(
                $request->string('id')->value(),
                $request->string('userName')->value(),
                $this->name($request),
                $request->boolean('active', true),
                $branchIds,
            );
        } catch (AvailabilityException $exception) {
            return response()->json(['detail' => $exception->getMessage(), 'status' => '409'], 409);
        }

        return response()->json($this->scim->toResource($user), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->authorizeTarget($request, $user);

        $request->validate([
            'schemas' => ['nullable', 'array'],
            'userName' => ['required', 'string', 'email'],
            'name' => ['nullable', 'array'],
            'name.givenName' => ['nullable', 'string', 'max:128'],
            'name.familyName' => ['nullable', 'string', 'max:128'],
            'active' => ['nullable', 'boolean'],
        ]);

        $updated = $this->scim->update(
            $user,
            $request->string('userName')->value(),
            $this->name($request),
            $request->boolean('active', true),
        );

        return response()->json($this->scim->toResource($updated));
    }

    public function show(Request $request, User $user): JsonResponse
    {
        $this->authorizeTarget($request, $user);

        return response()->json($this->scim->toResource($user));
    }

    public function patch(Request $request, User $user): JsonResponse
    {
        $this->authorizeTarget($request, $user);

        $request->validate([
            'schemas' => ['nullable', 'array'],
            'userName' => ['sometimes', 'required', 'string', 'email'],
            'name' => ['nullable', 'array'],
            'name.givenName' => ['nullable', 'string', 'max:128'],
            'name.familyName' => ['nullable', 'string', 'max:128'],
            'active' => ['nullable', 'boolean'],
        ]);

        $updated = $this->scim->update(
            $user,
            $request->filled('userName') ? $request->string('userName')->value() : $user->email,
            $this->name($request),
            $request->boolean('active', true),
        );

        return response()->json($this->scim->toResource($updated));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorizeTarget($request, $user);

        $this->scim->revoke($user);

        return response()->json(['meta' => ['resourceType' => 'User']]);
    }

    /**
     * @return array{givenName: string, familyName: string}
     */
    private function name(Request $request): array
    {
        return [
            'givenName' => $request->string('name.givenName')->value(),
            'familyName' => $request->string('name.familyName')->value(),
        ];
    }

    private function authorizeTarget(Request $request, User $user): void
    {
        abort_unless($this->scim->manages($user, $this->branchIds($request)), 404);
    }

    /**
     * @return list<int>
     */
    private function branchIds(Request $request): array
    {
        $branchIds = $this->consumer($request)->reachableBranchIds();

        abort_if($branchIds === [], 403, 'This directory token reaches no property.');

        return $branchIds;
    }

    private function consumer(Request $request): ApiConsumer
    {
        $accessToken = PersonalAccessToken::findToken((string) $request->bearerToken());

        $consumer = $accessToken?->tokenable;

        if (! $consumer instanceof ApiConsumer || ! $consumer->is_active) {
            abort(401, 'Invalid API token.');
        }

        return $consumer;
    }
}
