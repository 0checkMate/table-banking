@use('App\Support\Money')
@use('Illuminate\Support\Str')

<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ __('Loan repayment history') }}
            </h2>
            <a href="{{ route('loans.index') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                {{ __('Back to loans') }}
            </a>
        </div>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-4">
            <div class="bg-white shadow-sm sm:rounded-lg p-6 text-sm text-gray-900">
                <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                    <div>
                        <dt class="text-gray-600">{{ __('Borrower') }}</dt>
                        <dd class="font-medium">{{ $borrowerName }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-600">{{ __('Principal') }} ({{ $currency }})</dt>
                        <dd class="font-medium">{{ Money::format($principal) }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-600">{{ __('Term') }}</dt>
                        <dd class="font-medium">{{ $termMonths }} {{ Str::plural('month', $termMonths) }}</dd>
                    </div>
                    <div>
                        <dt class="text-gray-600">{{ __('Status') }}</dt>
                        <dd class="font-medium">{{ $status->name }}</dd>
                    </div>
                    @if (count($balance['installments']) > 0)
                        <div>
                            <dt class="text-gray-600">{{ __('Principal remaining') }} ({{ $currency }})</dt>
                            <dd class="font-medium">{{ Money::format($balance['principal_remaining']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-600">{{ __('Interest remaining') }} ({{ $currency }})</dt>
                            <dd class="font-medium">{{ Money::format($balance['interest_remaining']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-gray-600">{{ __('Total still owed') }} ({{ $currency }})</dt>
                            <dd class="font-medium">{{ Money::format($balance['total_remaining']) }}</dd>
                        </div>
                    @endif
                </dl>
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-x-auto">
                @if (count($balance['installments']) === 0)
                    <p class="p-6 text-gray-600">{{ __('This loan has no repayment schedule yet.') }}</p>
                @else
                    <table class="min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-gray-600">
                            <tr>
                                <th class="px-4 py-3 font-medium">{{ __('No.') }}</th>
                                <th class="px-4 py-3 font-medium">{{ __('Due date') }}</th>
                                <th class="px-4 py-3 font-medium">{{ __('Principal due') }}</th>
                                <th class="px-4 py-3 font-medium">{{ __('Principal paid') }}</th>
                                <th class="px-4 py-3 font-medium">{{ __('Principal remaining') }}</th>
                                <th class="px-4 py-3 font-medium">{{ __('Interest due') }}</th>
                                <th class="px-4 py-3 font-medium">{{ __('Interest paid') }}</th>
                                <th class="px-4 py-3 font-medium">{{ __('Interest remaining') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-gray-900">
                            @foreach ($balance['installments'] as $row)
                                <tr>
                                    <td class="px-4 py-3">{{ $row['sequence'] }}</td>
                                    <td class="px-4 py-3 whitespace-nowrap">{{ $row['due_on']->format('d M Y') }}</td>
                                    <td class="px-4 py-3">{{ Money::format($row['principal_due']) }}</td>
                                    <td class="px-4 py-3">{{ Money::format($row['principal_paid']) }}</td>
                                    <td class="px-4 py-3">{{ Money::format($row['principal_remaining']) }}</td>
                                    <td class="px-4 py-3">{{ Money::format($row['interest_due']) }}</td>
                                    <td class="px-4 py-3">{{ Money::format($row['interest_paid']) }}</td>
                                    <td class="px-4 py-3">{{ Money::format($row['interest_remaining']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
