<?php

namespace App\Http\Requests;

use App\Enums\RoleScope;
use App\Models\User;
use App\Services\UserAdministrationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            ...self::accessRules($this->actor()),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::accessMessages();
    }

    private function actor(): User
    {
        /** @var User $actor */
        $actor = $this->user();

        return $actor;
    }

    /**
     * Platform-admin flag, roles and branches, limited to what the actor
     * may grant so staff administration cannot escalate privileges or
     * reach another tenant's properties.
     *
     * @return array<string, mixed>
     */
    public static function accessRules(User $actor): array
    {
        $administration = app(UserAdministrationService::class);
        $branchIds = $administration->manageableBranchIds($actor);

        return [
            'is_global_admin' => $administration->isPlatformOwner($actor)
                ? ['sometimes', 'boolean']
                : ['sometimes', 'boolean', 'declined'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::in($administration->assignableRoleNames($actor)->all())],
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => array_filter([
                'integer',
                'exists:branches,id',
                $branchIds === null ? null : Rule::in($branchIds),
            ]),
            'default_branch_id' => ['required', 'integer', 'in_array:branch_ids.*'],
            'role_assignments' => ['sometimes', 'array'],
            'role_assignments.*.role' => ['required', 'string', Rule::in($administration->assignableRoleNames($actor)->all())],
            'role_assignments.*.scope_type' => ['sometimes', 'string', Rule::in([RoleScope::Global->value, RoleScope::Tenant->value, RoleScope::Branch->value])],
            'role_assignments.*.tenant_id' => ['nullable', 'integer', 'exists:tenants,id'],
            'role_assignments.*.branch_id' => array_filter([
                'nullable',
                'integer',
                'exists:branches,id',
                $branchIds === null ? null : Rule::in($branchIds),
            ]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function accessMessages(): array
    {
        return [
            'is_global_admin.declined' => 'Only platform owners can grant platform admin access.',
            'roles.*.in' => 'You are not allowed to assign the :input role.',
            'branch_ids.*.in' => 'You can only assign staff to your own properties.',
            'default_branch_id.in_array' => 'The default property must be one of the selected properties.',
        ];
    }
}
