@if (session('banner'))
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-6">
        <div x-data="{ open: true }"
             x-init="setTimeout(() => open = false, 5000)"
             x-show="open"
             x-transition
             role="status"
             class="flex items-start justify-between rounded-md bg-green-50 p-4 text-sm text-green-800">
            <span>{{ session('banner') }}</span>
            <button type="button" x-on:click="open = false" class="ml-4 text-green-800 hover:text-green-900" aria-label="{{ __('Dismiss') }}">&times;</button>
        </div>
    </div>
@endif
