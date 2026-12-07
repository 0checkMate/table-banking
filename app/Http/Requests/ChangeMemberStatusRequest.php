<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\MemberStatus;
use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ChangeMemberStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageMembers', Member::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::enum(MemberStatus::class)],
        ];
    }
}
