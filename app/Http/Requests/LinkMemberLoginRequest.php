<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;

final class LinkMemberLoginRequest extends FormRequest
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
            'email' => ['bail', 'required', 'string', 'max:255'],
        ];
    }
}
