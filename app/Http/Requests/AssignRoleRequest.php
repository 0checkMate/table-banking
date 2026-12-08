<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\GroupRole;
use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AssignRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('assignRoles', Member::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'role' => ['bail', 'required', Rule::enum(GroupRole::class)],
        ];
    }
}
