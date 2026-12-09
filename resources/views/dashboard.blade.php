@use('App\Support\Money')

<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    {{ __("You're logged in!") }}
                </div>

                @if ($figures !== null)
                    <div class="border-t border-gray-100 p-6 text-sm text-gray-900">
                        <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                            <div>
                                <dt class="text-gray-600">{{ __('Your savings') }} ({{ $figures['currency'] }})</dt>
                                <dd class="font-medium" data-figure="savings">{{ Money::format($figures['savings']) }}</dd>
                            </div>
                            <div>
                                <dt class="text-gray-600">{{ __('Available to borrow') }} ({{ $figures['currency'] }})</dt>
                                <dd class="font-medium" data-figure="available-limit">{{ Money::format($figures['available_limit']) }}</dd>
                            </div>
                            @if ($figures['cash_position'] !== null)
                                <div>
                                    <dt class="text-gray-600">{{ __('Group cash position') }} ({{ $figures['currency'] }})</dt>
                                    <dd class="font-medium" data-figure="cash-position">{{ Money::format($figures['cash_position']) }}</dd>
                                </div>
                            @endif
                            @if ($figures['awaiting_decision'] !== null)
                                <div>
                                    <dt class="text-gray-600">{{ __('Loans awaiting a decision') }}</dt>
                                    <dd class="font-medium" data-figure="awaiting-decision">{{ $figures['awaiting_decision'] }}</dd>
                                </div>
                            @endif
                            @if ($figures['awaiting_disbursement'] !== null)
                                <div>
                                    <dt class="text-gray-600">{{ __('Loans awaiting disbursement') }}</dt>
                                    <dd class="font-medium" data-figure="awaiting-disbursement">{{ $figures['awaiting_disbursement'] }}</dd>
                                </div>
                            @endif
                        </dl>
                    </div>

                    <div class="border-t border-gray-100 p-6 text-sm text-gray-900">
                        <a href="{{ route('members.statement', $figures['member_id']) }}" class="font-medium text-indigo-600 hover:text-indigo-800">{{ __('Your statement') }}</a>
                    </div>

                    <div class="border-t border-gray-100 p-6 text-sm text-gray-900">
                        @if (count($figures['loans']) === 0)
                            <p class="text-gray-600">{{ __('You have no disbursed loans.') }}</p>
                        @else
                            <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                                @foreach ($figures['loans'] as $loan)
                                    <div>
                                        <dt class="text-gray-600">{{ __('Still owed on loan of') }} {{ Money::format($loan['principal']) }} ({{ $figures['currency'] }})</dt>
                                        <dd class="font-medium" data-figure="loan-owed">{{ Money::format($loan['total_remaining']) }}</dd>
                                    </div>
                                @endforeach
                            </dl>
                        @endif
                    </div>
                @endif

                @if (app(\App\Support\CurrentGroup::class)->id() === null)
                    <div class="border-t border-gray-100 p-6 text-gray-900">
                        <p class="mb-3">{{ __('You are not a member of any group yet.') }}</p>
                        <a href="{{ route('groups.create') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                            {{ __('Create a group') }}
                        </a>
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
