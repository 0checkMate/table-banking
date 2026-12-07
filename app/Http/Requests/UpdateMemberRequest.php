<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Member;
use App\Support\CurrentGroup;
use App\Support\PhoneNumberNormaliser;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageMembers', Member::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        if (! is_string($phone)) {
            return;
        }

        $normalised = app(PhoneNumberNormaliser::class)->normalise($phone);

        if ($normalised !== null) {
            $this->merge(['phone' => $normalised]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $groupId = app(CurrentGroup::class)->id();
        $member = $this->route('member');
        $ignoreId = $member instanceof Member ? $member->id : null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => [
                'bail',
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (app(PhoneNumberNormaliser::class)->normalise((string) $value) === null) {
                        $fail('Enter a valid phone number.');
                    }
                },
                Rule::unique('members', 'phone')
                    ->where('group_id', $groupId)
                    ->ignore($ignoreId),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['phone.unique' => 'That phone number already belongs to a member of this group.'];
    }
}
