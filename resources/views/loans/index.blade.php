@use('App\Enums\ApprovalDecision')
@use('App\Enums\LoanStatus')
@use('App\Models\Loan')
@use('App\Support\Money')
@use('Illuminate\Support\Str')

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Loans') }}
            </h2>
            @can('requestLoan', Loan::class)
                <a href="{{ route('loans.create') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                    {{ __('Request a loan') }}
                </a>
            @endcan
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <x-input-error :messages="$errors->get('decision')" />
            <x-input-error :messages="$errors->get('disbursement')" />
            <x-input-error :messages="$errors->get('repayment')" />
            <x-input-error :messages="$errors->get('amount')" />
            <x-input-error :messages="$errors->get('occurred_on')" />
            <x-input-error :messages="$errors->get('reference')" />

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                @forelse ($loans as $loan)
                    @if ($loop->first)
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-left text-gray-600">
                                <tr>
                                    <th class="px-4 py-3 font-medium">{{ __('Borrower') }}</th>
                                    <th class="px-4 py-3 font-medium">{{ __('Principal') }} ({{ $currency }})</th>
                                    <th class="px-4 py-3 font-medium">{{ __('Term') }}</th>
                                    <th class="px-4 py-3 font-medium">{{ __('Status') }}</th>
                                    <th class="px-4 py-3 font-medium">{{ __('Requested') }}</th>
                                    <th class="px-4 py-3 font-medium">{{ __('Progress') }}</th>
                                    <th class="px-4 py-3 font-medium"><span class="sr-only">{{ __('Actions') }}</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 text-gray-900">
                    @endif

                    <tr>
                        @php
                            // Interface hint only (decision 35): the actions remain authoritative.
                            // Compared by USER id, never by member id.
                            $ownLoan = $loan->member->user_id !== null && (int) $loan->member->user_id === $viewerId;
                        @endphp
                        <td class="px-4 py-3">{{ $loan->member->name }}</td>
                        <td class="px-4 py-3">{{ Money::format($loan->principal) }}</td>
                        <td class="px-4 py-3">{{ $loan->term_months }} {{ Str::plural('month', $loan->term_months) }}</td>
                        <td class="px-4 py-3">{{ $loan->status->name }}</td>
                        <td class="px-4 py-3">{{ $loan->requested_on?->format('d M Y') }}</td>
                        <td class="px-4 py-3">{{ $loan->approvals_count }} of {{ $approvalsRequired }} approvals</td>
                        <td class="px-4 py-3">
                            @can('viewRepayments', $loan)
                                <a href="{{ route('loans.show', $loan) }}" class="text-indigo-700 hover:underline">{{ __('View') }}</a>
                            @endcan

                            @if ($loan->status === LoanStatus::Requested && ! $ownLoan)
                                @can('decideLoan', Loan::class)
                                    <form method="POST" action="{{ route('loans.decide', $loan) }}" class="inline-flex gap-2">
                                        @csrf
                                        <button type="submit" name="decision" value="{{ ApprovalDecision::Approved->value }}" class="text-green-700 hover:underline">{{ __('Approve') }}</button>
                                        <button type="submit" name="decision" value="{{ ApprovalDecision::Rejected->value }}" class="text-red-700 hover:underline">{{ __('Reject') }}</button>
                                    </form>
                                @endcan
                            @endif

                            @if ($loan->status === LoanStatus::Approved && ! $ownLoan)
                                @can('disburseLoan', Loan::class)
                                    <form method="POST" action="{{ route('loans.disburse', $loan) }}">
                                        @csrf
                                        <button type="submit" class="text-indigo-700 hover:underline">{{ __('Disburse') }}</button>
                                    </form>
                                @endcan
                            @endif
                            @if ($loan->status === LoanStatus::Disbursed && ! $ownLoan)
                                @can('recordRepayment', Loan::class)
                                    <form method="POST" action="{{ route('loans.repay', $loan) }}" class="mt-2 flex flex-wrap items-center gap-2">
                                        @csrf
                                        <input type="text" name="amount" inputmode="decimal" placeholder="{{ __('Amount') }}" required class="w-28 rounded-md border-gray-300 text-sm">
                                        <input type="date" name="occurred_on" value="{{ now()->format('Y-m-d') }}" max="{{ now()->format('Y-m-d') }}" required class="rounded-md border-gray-300 text-sm">
                                        <input type="text" name="reference" maxlength="40" placeholder="{{ __('M-Pesa code') }}" class="w-32 rounded-md border-gray-300 text-sm">
                                        <button type="submit" class="text-indigo-700 hover:underline">{{ __('Record repayment') }}</button>
                                    </form>
                                @endcan
                            @endif
                        </td>
                    </tr>

                    @if ($loop->last)
                            </tbody>
                        </table>
                    @endif
                @empty
                    <p class="p-6 text-gray-600">{{ __('No loans have been requested yet.') }}</p>
                @endforelse
            </div>
        </div>
    </div>
</x-app-layout>
