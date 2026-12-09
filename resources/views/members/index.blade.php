<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Members') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white shadow-sm sm:rounded-lg p-6">
                <x-input-error :messages="$errors->get('member')" class="mb-4" />

                <div class="mb-4">
                    <a href="{{ route('members.create') }}" class="text-sm text-indigo-600 hover:text-indigo-900">
                        {{ __('Add a member') }}
                    </a>
                </div>

                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead>
                        <tr class="text-left text-gray-500">
                            <th class="py-2 pe-4">{{ __('Name') }}</th>
                            <th class="py-2 pe-4">{{ __('Phone') }}</th>
                            <th class="py-2 pe-4">{{ __('Status') }}</th>
                            @if ($showAccess)
                                <th class="py-2 pe-4">{{ __('Login') }}</th>
                                <th class="py-2 pe-4">{{ __('Role') }}</th>
                            @endif
                            <th class="py-2"><span class="sr-only">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($members as $member)
                            <tr>
                                <td class="py-2 pe-4">{{ $member->name }}</td>
                                <td class="py-2 pe-4 whitespace-nowrap">{{ $member->phone }}</td>
                                <td class="py-2 pe-4">{{ ucfirst($member->status->value) }}</td>
                                @if ($showAccess)
                                    <td class="py-2 pe-4">{{ $member->user_id === null ? __('Not linked') : __('Linked') }}</td>
                                    <td class="py-2 pe-4">{{ $member->user_id === null ? '' : ucfirst((string) $member->user?->getRoleNames()->first()) }}</td>
                                @endif
                                <td class="py-2">
                                    <div class="flex items-center gap-4">
                                        <a href="{{ route('members.edit', $member) }}" class="text-indigo-600 hover:text-indigo-900">{{ __('Edit') }}</a>
                                        @can('viewStatement', $member)
                                            <a href="{{ route('members.statement', $member) }}" class="text-indigo-600 hover:text-indigo-900">{{ __('Statement') }}</a>
                                        @endcan
                                        @can('manageMembers', App\Models\Member::class)
                                            <form method="POST" action="{{ route('members.status', $member) }}">
                                                @csrf
                                                @method('PUT')
                                                @if ($member->status === App\Enums\MemberStatus::Active)
                                                    <input type="hidden" name="status" value="exited">
                                                    <button type="submit" class="text-red-600 hover:text-red-900">{{ __('Exit') }}</button>
                                                @else
                                                    <input type="hidden" name="status" value="active">
                                                    <button type="submit" class="text-green-700 hover:text-green-900">{{ __('Reactivate') }}</button>
                                                @endif
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
