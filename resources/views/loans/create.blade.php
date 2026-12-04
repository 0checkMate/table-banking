<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Request a loan') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <form method="POST" action="{{ route('loans.store') }}" class="space-y-6">
                    @csrf

                    <x-input-error :messages="$errors->get('loan')" />

                    <div>
                        <x-input-label for="principal" :value="__('Amount')" />
                        <x-text-input id="principal" name="principal" type="text" inputmode="decimal"
                                      class="mt-1 block w-full" :value="old('principal')" required />
                        <x-input-error :messages="$errors->get('principal')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="term_months" :value="__('Term (months)')" />
                        <x-text-input id="term_months" name="term_months" type="number" min="1" max="120" step="1"
                                      class="mt-1 block w-full" :value="old('term_months')" required />
                        <x-input-error :messages="$errors->get('term_months')" class="mt-2" />
                    </div>

                    <x-primary-button>{{ __('Submit request') }}</x-primary-button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
