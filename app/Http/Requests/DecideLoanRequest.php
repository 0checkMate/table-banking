<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ApprovalDecision;
use App\Models\Loan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DecideLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('decideLoan', Loan::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::enum(ApprovalDecision::class)],
        ];
    }
}
