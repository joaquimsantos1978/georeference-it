{{-- One notification, as listed by the navbar bell and the notifications page (see NotificationPresenter). --}}
@props(['item'])
@php
    $rowClass = 'block p-3 border-b border-gray-100 dark:border-gray-700 '
        . ($item['read'] ? '' : 'bg-green-50 dark:bg-green-900/20 ')
        . ($item['link'] ? 'hover:bg-gray-50 dark:hover:bg-gray-700/50' : '');
    $tag = $item['link'] ? 'a' : 'div';
@endphp
<{{ $tag }} @if($item['link']) href="{{ route('notifications.open', $item['id']) }}" @endif class="{{ $rowClass }}">
    <p class="text-sm {{ $item['read'] ? 'text-gray-500 dark:text-gray-400' : 'font-medium text-gray-900 dark:text-gray-100' }}" dir="auto">{{ $item['title'] }}</p>
    @foreach($item['lines'] as $line)
        <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 break-words" dir="auto">{{ $line }}</p>
    @endforeach
    <p class="text-xs text-gray-400 mt-1">{{ $item['time'] }}</p>
</{{ $tag }}>
