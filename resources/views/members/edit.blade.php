<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Edit member') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <x-input-error :messages="$errors->get('member')" class="mb-4" />

                <form method="POST" action="{{ route('members.update', $member) }}" class="space-y-6">
                    @csrf
                    @method('PUT')

                    <div>
                        <x-input-label for="name" :value="__('Full name')" />
                        <x-text-input id="name" name="name" type="text"
                                      class="mt-1 block w-full" :value="old('name', $member->name)" maxlength="255" required />
                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="phone" :value="__('Phone number')" />
                        <x-text-input id="phone" name="phone" type="tel" inputmode="tel"
                                      class="mt-1 block w-full" :value="old('phone', $member->phone)" required />
                        <x-input-error :messages="$errors->get('phone')" class="mt-2" />
                    </div>

                    <div class="flex items-center gap-4">
                        <x-primary-button>{{ __('Save changes') }}</x-primary-button>
                        <a href="{{ route('members.index') }}" class="text-sm text-gray-600 hover:text-gray-900">{{ __('Cancel') }}</a>
                    </div>
                </form>

                @if ($canAssign)
                    <div class="mt-8 border-t border-gray-200 pt-6">
                        @if ($member->user_id === null)
                            <form method="POST" action="{{ route('members.login', $member) }}" class="space-y-4">
                                @csrf
                                @method('PUT')

                                <div>
                                    <x-input-label for="email" :value="__('Registered email address')" />
                                    <x-text-input id="email" name="email" type="email"
                                                  class="mt-1 block w-full" maxlength="255" required />
                                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                                </div>

                                <x-primary-button>{{ __('Link login') }}</x-primary-button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('members.role', $member) }}" class="space-y-4">
                                @csrf
                                @method('PUT')

                                <div>
                                    <x-input-label for="role" :value="__('Role')" />
                                    <select id="role" name="role" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required>
                                        @foreach (App\Enums\GroupRole::cases() as $role)
                                            <option value="{{ $role->value }}" @selected($role->value === $currentRole)>{{ ucfirst($role->value) }}</option>
                                        @endforeach
                                    </select>
                                    <x-input-error :messages="$errors->get('role')" class="mt-2" />
                                </div>

                                <x-primary-button>{{ __('Assign role') }}</x-primary-button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
