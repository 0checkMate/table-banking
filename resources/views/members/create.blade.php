<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Add a member') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <x-input-error :messages="$errors->get('member')" class="mb-4" />

                <form method="POST" action="{{ route('members.store') }}" class="space-y-6">
                    @csrf

                    <div>
                        <x-input-label for="name" :value="__('Full name')" />
                        <x-text-input id="name" name="name" type="text"
                                      class="mt-1 block w-full" :value="old('name')" maxlength="255" required />
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="phone" :value="__('Phone number')" />
                        <x-text-input id="phone" name="phone" type="tel" inputmode="tel"
                                      class="mt-1 block w-full" :value="old('phone')" required />
                        <x-input-error :messages="$errors->get('phone')" class="mt-2" />
                    </div>

                    <x-primary-button>{{ __('Add member') }}</x-primary-button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
