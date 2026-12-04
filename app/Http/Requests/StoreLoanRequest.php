<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Loan;
use App\Rules\PositiveMoneyAmount;
use Illuminate\Foundation\Http\FormRequest;

final class StoreLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('requestLoan', Loan::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'principal' => ['bail', 'required', 'string', new PositiveMoneyAmount],
            'term_months' => ['bail', 'required', 'integer', 'min:1', 'max:120'],
        ];
    }
}
