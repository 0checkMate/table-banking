<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\MemberStatus;
use App\Models\LedgerEntry;
use App\Support\CurrentGroup;
use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

final class StoreContributionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('recordContribution', LedgerEntry::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $groupId = app(CurrentGroup::class)->id();

        return [
            'member_id' => [
                'required',
                'integer',
                Rule::exists('members', 'id')
                    ->where('group_id', $groupId)
                    ->where('status', MemberStatus::Active->value),
            ],
            'amount' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    try {
                        $positive = Money::fromDecimalString((string) $value)->minorUnits > 0;
                    } catch (InvalidArgumentException) {
                        $fail('The amount must be a number with at most two decimal places.');

                        return;
                    }

                    if (! $positive) {
                        $fail('The amount must be greater than zero.');
                    }
                },
            ],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:40'],
        ];
    }
}
