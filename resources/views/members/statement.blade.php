@use('App\Support\Money')

<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Statement') }}: <span data-figure="member-name">{{ $statement['member_name'] }}</span>
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <h3 class="mb-4 font-medium text-gray-900">{{ __('Ledger entries') }} ({{ $statement['currency'] }})</h3>
                @if (count($statement['entries']) === 0)
                    <p class="text-sm text-gray-600">{{ __('No ledger entries yet.') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead>
                                <tr class="text-left text-gray-500">
                                    <th class="py-2 pe-4">{{ __('Date') }}</th>
                                    <th class="py-2 pe-4">{{ __('Type') }}</th>
                                    <th class="py-2 pe-4">{{ __('Direction') }}</th>
                                    <th class="py-2 pe-4">{{ __('Amount') }}</th>
                                    <th class="py-2">{{ __('Reference') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($statement['entries'] as $entry)
                                    <tr>
                                        <td class="py-2 pe-4 whitespace-nowrap">{{ $entry['occurred_on']->toDateString() }}</td>
                                        <td class="py-2 pe-4">{{ ucfirst($entry['type']->value) }}</td>
                                        <td class="py-2 pe-4">{{ ucfirst($entry['direction']->value) }}</td>
                                        <td class="py-2 pe-4" data-figure="entry-amount">{{ Money::format($entry['amount']) }}</td>
                                        <td class="py-2">{{ $entry['reference'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <h3 class="mb-4 font-medium text-gray-900">{{ __('Loans') }} ({{ $statement['currency'] }})</h3>
                @if (count($statement['loans']) === 0)
                    <p class="text-sm text-gray-600">{{ __('No loans yet.') }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead>
                                <tr class="text-left text-gray-500">
                                    <th class="py-2 pe-4">{{ __('Status') }}</th>
                                    <th class="py-2 pe-4">{{ __('Principal') }}</th>
                                    <th class="py-2 pe-4">{{ __('Term (months)') }}</th>
                                    <th class="py-2">{{ __('Still owed') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($statement['loans'] as $loan)
                                    <tr>
                                        <td class="py-2 pe-4">{{ ucfirst($loan['status']->value) }}</td>
                                        <td class="py-2 pe-4">{{ Money::format($loan['principal']) }}</td>
                                        <td class="py-2 pe-4">{{ $loan['term_months'] }}</td>
                                        <td class="py-2" data-figure="loan-owed">{{ $loan['total_remaining'] === null ? '—' : Money::format($loan['total_remaining']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
