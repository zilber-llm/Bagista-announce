@php
    $announceShortcutActive = request()->routeIs('admin.marketing.announcements.*');
@endphp

<nav aria-label="{{ trans('announce::app.menu.title') }}" class="fixed bottom-4 z-30 rounded-md border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900" style="inset-inline-end: 1rem">
    <a
        data-announce-shortcut
        @if ($announceShortcutActive) aria-current="page" @endif
        href="{{ route('admin.marketing.announcements.index') }}"
        @class([
            'inline-flex rounded-md px-2 py-1 text-sm hover:underline',
            'font-semibold text-blue-600 dark:text-blue-400' => $announceShortcutActive,
            'text-gray-700 dark:text-gray-200' => ! $announceShortcutActive,
        ])
    >
        {{ trans('announce::app.menu.title') }}
    </a>
</nav>
