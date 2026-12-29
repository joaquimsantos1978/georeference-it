<x-layouts.app>
    <x-slot name="title">{{ __('Notifications') }} — georeference.it</x-slot>

    <div class="max-w-2xl mx-auto space-y-4">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ __('Notifications') }}</h1>
            @if($hasUnread)
                <a href="{{ route('notifications.read-all') }}" class="text-sm text-green-600 hover:underline">{{ __('Mark all as read') }}</a>
            @endif
        </div>

        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
            @forelse($items as $item)
                <x-notification-item :item="$item" />
            @empty
                <p class="p-5 text-sm text-gray-400 text-center">{{ __('No notifications yet') }}</p>
            @endforelse
        </div>

        {{ $items->links() }}
    </div>
</x-layouts.app>
