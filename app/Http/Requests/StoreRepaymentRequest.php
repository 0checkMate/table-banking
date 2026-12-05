<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Loan;
use App\Rules\PositiveMoneyAmount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreRepaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('recordRepayment', Loan::class) ?? false;
    }

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['bail', 'required', 'string', new PositiveMoneyAmount],
            'occurred_on' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:40'],
        ];
    }
}
