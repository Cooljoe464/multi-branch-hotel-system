<?php

namespace App\Http\Requests;

use App\Enums\RoleScope;
use App\Models\User;
use App\Services\UserAdministrationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UpdateRoleRequest extends FormRequest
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
        /** @var Role $role */
        $role = $this->route('role');
        /** @var User|null $actor */
        $actor = $this->user();
        $isPlatformOwner = $actor !== null && app(UserAdministrationService::class)->isPlatformOwner($actor);

        $allowedScopes = $isPlatformOwner
            ? [RoleScope::Global->value, RoleScope::Tenant->value, RoleScope::Branch->value]
            : [RoleScope::Tenant->value, RoleScope::Branch->value];

        return [
            'name' => 'sometimes|string|max:255|unique:roles,name,'.$role->id,
            'scope_type' => ['sometimes', 'string', Rule::in($allowedScopes)],
            'permissions' => 'required|array',
            'permissions.*' => array_filter([
                'string',
                'exists:permissions,name',
                $isPlatformOwner ? null : 'not_regex:/^platform\./',
            ]),
        ];
    }
}
