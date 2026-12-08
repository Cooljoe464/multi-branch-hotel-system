<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->targetUser()) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $actor */
        $actor = $this->user();

        return [
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|max:255|unique:users,email,'.$this->targetUser()->id,
            'password' => 'nullable|string|min:8|confirmed',
            ...StoreUserRequest::accessRules($actor),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return StoreUserRequest::accessMessages();
    }

    private function targetUser(): User
    {
        /** @var User $user */
        $user = $this->route('user');

        return $user;
    }
}
