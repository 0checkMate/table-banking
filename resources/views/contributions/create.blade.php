<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Record contribution') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <form method="POST" action="{{ route('contributions.store') }}" class="space-y-6">
                    @csrf

                    <div>
                        <x-input-label for="member_id" :value="__('Member')" />
                        <select id="member_id" name="member_id" required
                                class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                            <option value="">{{ __('Select a member') }}</option>
                            @foreach ($members as $member)
                                <option value="{{ $member->id }}" @selected((string) old('member_id') === (string) $member->id)>
                                    {{ $member->name }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('member_id')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="amount" :value="__('Amount')" />
                        <x-text-input id="amount" name="amount" type="text" inputmode="decimal"
                                      class="mt-1 block w-full" :value="old('amount')" required />
                        <x-input-error :messages="$errors->get('amount')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="occurred_on" :value="__('Date received')" />
                        <x-text-input id="occurred_on" name="occurred_on" type="date"
                                      class="mt-1 block w-full" :value="old('occurred_on', now()->toDateString())"
                                      :max="now()->toDateString()" required />
                        <x-input-error :messages="$errors->get('occurred_on')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="reference" :value="__('M-Pesa code or reference (optional)')" />
                        <x-text-input id="reference" name="reference" type="text"
                                      class="mt-1 block w-full" :value="old('reference')" maxlength="40" />
                        <x-input-error :messages="$errors->get('reference')" class="mt-2" />
                    </div>

                    <x-primary-button>{{ __('Record contribution') }}</x-primary-button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>