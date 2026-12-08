<?php

namespace App\Http\Requests;

use App\Enums\RoleScope;
use App\Models\User;
use App\Services\UserAdministrationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoleRequest extends FormRequest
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
        /** @var User|null $actor */
        $actor = $this->user();
        $isPlatformOwner = $actor !== null && app(UserAdministrationService::class)->isPlatformOwner($actor);

        $allowedScopes = $isPlatformOwner
            ? [RoleScope::Global->value, RoleScope::Tenant->value, RoleScope::Branch->value]
            : [RoleScope::Tenant->value, RoleScope::Branch->value];

        return [
            'name' => 'required|string|max:255|unique:roles,name',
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
