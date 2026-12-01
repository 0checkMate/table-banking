@php($groups = auth()->user()->activeGroups())

@if ($groups->count() > 1)
    <form method="POST" action="{{ route('current-group.update') }}" class="flex items-center gap-2">
        @csrf
        @method('PUT')

        <label for="group_id_{{ $idSuffix }}" class="sr-only">{{ __('Group') }}</label>
        <select id="group_id_{{ $idSuffix }}" name="group_id"
                class="border-gray-300 rounded-md shadow-sm text-sm py-1">
            @foreach ($groups as $group)
                <option value="{{ $group->id }}" @selected($group->id === app(\App\Support\CurrentGroup::class)->id())>
                    {{ $group->name }}
                </option>
            @endforeach
        </select>

        <x-secondary-button type="submit">{{ __('Switch') }}</x-secondary-button>
    </form>
@endif
