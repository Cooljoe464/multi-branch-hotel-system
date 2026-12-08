<?php

namespace App\Services\Scim;

use App\Exceptions\AvailabilityException;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * SCIM 2.0 user provisioning for corporate directories into the
 * property management users. Directory identities live behind the SCIM
 * issuer namespace so the same human can later be linked to an SSO
 * identity without colliding with local accounts.
 */
class ScimService
{
    private const ISSUER = 'scim';

    /**
     * @param  list<int>  $branchIds
     * @return Collection<int, User>
     */
    public function listForBranches(array $branchIds): Collection
    {
        return User::query()
            ->where('sso_issuer', self::ISSUER)
            ->where('is_global_admin', false)
            ->whereHas('branches', fn ($query) => $query->whereIn('branches.id', $branchIds))
            ->whereDoesntHave('branches', fn ($query) => $query->whereNotIn('branches.id', $branchIds))
            ->orderBy('id')
            ->get();
    }

    /**
     * Whether a directory reaching these branches may manage the account:
     * only directory-provisioned, non-platform accounts working solely within
     * those branches.
     *
     * @param  list<int>  $branchIds
     */
    public function manages(User $user, array $branchIds): bool
    {
        if ($user->sso_issuer !== self::ISSUER || $user->is_global_admin) {
            return false;
        }

        $userBranchIds = $user->branches()->pluck('branches.id')->map(fn (mixed $id): int => is_numeric($id) ? (int) $id : 0);

        return $userBranchIds->isNotEmpty() && $userBranchIds->diff($branchIds)->isEmpty();
    }

    /**
     * Provision (or re-provision) the directory identity onto the directory's
     * branches. A subject another directory already manages is refused rather
     * than taken over.
     *
     * @param  list<int>  $branchIds
     * @param  array{givenName: string, familyName: string}  $name
     *
     * @throws AvailabilityException
     */
    public function create(string $subject, string $userName, array $name, bool $active, array $branchIds): User
    {
        $email = strtolower(trim($userName));
        $user = User::query()
            ->where('sso_issuer', self::ISSUER)
            ->where('sso_subject', $subject)
            ->first();

        if ($user !== null && ! $this->manages($user, $branchIds)) {
            throw new AvailabilityException('SCIM_CONFLICT', 'This directory subject is already provisioned elsewhere.');
        }

        if ($user === null) {
            $user = User::create([
                'name' => $this->displayName($name),
                'email' => $email,
                'password' => Str::random(32),
                'branch_id' => $branchIds[0],
                'sso_issuer' => self::ISSUER,
                'sso_subject' => $subject,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->branches()->syncWithoutDetaching($branchIds);
        }

        if ($user->email !== $email) {
            $user->forceFill(['email' => $email])->save();
        }

        if ($active) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return $user->refresh();
    }

    /**
     * @param  array{givenName: string, familyName: string}  $name
     */
    public function update(User $user, string $userName, array $name, bool $active): User
    {
        $user->forceFill([
            'email' => strtolower(trim($userName)),
            'name' => $this->displayName($name),
        ])->save();

        if (! $active) {
            $user->delete();

            return $user;
        }

        return $user->refresh();
    }

    public function revoke(User $user): void
    {
        $user->delete();
    }

    /**
     * @param  array{givenName: string, familyName: string}  $name
     */
    private function displayName(array $name): string
    {
        return trim($name['givenName'].' '.$name['familyName']);
    }

    /**
     * @return array<string, mixed>
     */
    public function toResource(User $user): array
    {
        return [
            'id' => (string) $user->id,
            'userName' => $user->email,
            'name' => [
                'givenName' => $user->name,
                'familyName' => '',
            ],
            'emails' => [
                [
                    'value' => $user->email,
                    'primary' => true,
                    'type' => 'work',
                ],
            ],
            'meta' => [
                'resourceType' => 'User',
                'createdAt' => $user->created_at?->toIso8601String(),
            ],
        ];
    }
}
