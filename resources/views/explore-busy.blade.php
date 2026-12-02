<x-layouts.app title="Explore">
    <div class="max-w-xl mx-auto mt-16 text-center space-y-4">
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ __('Explore') }}</h1>
        <p class="text-gray-600 dark:text-gray-300">{{ __('This list is taking too long to load right now. Please try again in a minute.') }}</p>
        <a href="{{ route('explore') }}" class="inline-block text-sm text-green-600 hover:underline">{{ __('Explore') }}</a>
    </div>
</x-layouts.app>
