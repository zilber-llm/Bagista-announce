<x-admin::layouts>
    <x-slot:title>
        @lang('announce::app.admin.title')
    </x-slot>

    <div class="flex items-center justify-between gap-4 max-sm:flex-wrap">
        <p class="text-xl font-bold text-gray-800 dark:text-white">
            @lang('announce::app.admin.heading')
        </p>
    </div>

    <p class="mt-1 max-w-3xl text-sm text-gray-500 dark:text-gray-400">
        @lang('announce::app.admin.intro')
    </p>

    {{-- Flash messages (inline styles so colors survive Tailwind purge) --}}
    @php
        $flashStyles = [
            'success' => 'background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;',
            'warning' => 'background:#fffbeb;border:1px solid #fde68a;color:#92400e;',
            'error'   => 'background:#fef2f2;border:1px solid #fecaca;color:#991b1b;',
        ];
    @endphp
    @foreach ($flashStyles as $type => $style)
        @if (session($type))
            <div class="mt-4 rounded-md px-4 py-3 text-sm" style="{{ $style }}">
                {{ session($type) }}
            </div>
        @endif
    @endforeach

    @php
        $statusMap = [
            'queued'  => ['label' => trans('announce::app.admin.status.queued'),  'color' => '#6b7280'],
            'sending' => ['label' => trans('announce::app.admin.status.sending'), 'color' => '#b45309'],
            'done'    => ['label' => trans('announce::app.admin.status.done'),    'color' => '#15803d'],
            'failed'  => ['label' => trans('announce::app.admin.status.failed'),  'color' => '#b91c1c'],
        ];
        $hasActive = collect($cards)->contains(
            fn ($c) => $c['last'] && in_array($c['last']->status, ['queued', 'sending'])
        );
    @endphp

    @if (empty($cards))
        <div class="mt-6 rounded-lg border border-dashed border-gray-300 p-10 text-center text-gray-500 dark:border-gray-700 dark:text-gray-400">
            @lang('announce::app.admin.empty')
        </div>
    @else
        <div class="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($cards as $card)
                @php $product = $card['product']; @endphp

                <div class="flex flex-col rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                    <div class="flex gap-4">
                        <div class="h-24 w-16 shrink-0 overflow-hidden rounded-md border bg-gray-50 dark:border-gray-800 dark:bg-gray-950">
                            @if ($card['image'])
                                <img src="{{ $card['image'] }}" alt="{{ $card['name'] }}" class="h-full w-full object-cover">
                            @endif
                        </div>

                        <div class="min-w-0 flex-1">
                            <p class="truncate font-semibold text-gray-800 dark:text-white" title="{{ $card['name'] }}">
                                {{ $card['name'] }}
                            </p>
                            <p class="mt-0.5 text-xs text-gray-400">{{ $card['sku'] }}</p>

                            <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                                @if ($card['total'] > 0)
                                    <x-admin::modal ref="subsModal{{ $product->id }}">
                                        <x-slot:toggle>
                                            <button type="button" class="text-blue-600 hover:underline dark:text-blue-400" title="@lang('announce::app.admin.subs_open')">
                                                @lang('announce::app.admin.subscribed'): <b>{{ $card['total'] }}</b>
                                            </button>
                                        </x-slot>

                                        <x-slot:header>
                                            <p class="text-lg font-bold text-gray-800 dark:text-white">
                                                @lang('announce::app.admin.subs_title', ['name' => $card['name']])
                                            </p>
                                        </x-slot>

                                        <x-slot:content>
                                            <form method="POST" action="{{ route('announce.admin.subscribers') }}">
                                                @csrf
                                                <input type="hidden" name="product_id" value="{{ $product->id }}">

                                                <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">
                                                    @lang('announce::app.admin.subs_hint')
                                                </p>

                                                <div class="max-h-[50vh] overflow-auto rounded-md border dark:border-gray-800">
                                                    <table class="w-full text-sm">
                                                        <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500 dark:bg-gray-950 dark:text-gray-400">
                                                            <tr>
                                                                <th class="px-3 py-2 font-medium">@lang('announce::app.admin.col_date')</th>
                                                                <th class="px-3 py-2 font-medium">@lang('announce::app.admin.col_email')</th>
                                                                <th class="px-3 py-2 text-center font-medium">@lang('announce::app.admin.col_sent')</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach ($card['subscribers'] as $s)
                                                                <tr class="border-t dark:border-gray-800">
                                                                    <td class="whitespace-nowrap px-3 py-2 text-gray-500 dark:text-gray-400">
                                                                        {{ \Illuminate\Support\Carbon::parse($s->created_at)->format('d.m.Y H:i') }}
                                                                    </td>
                                                                    <td class="px-3 py-2 text-gray-800 dark:text-gray-200">
                                                                        {{ $s->email }}
                                                                    </td>
                                                                    <td class="px-3 py-2 text-center">
                                                                        <input type="hidden" name="ids[]" value="{{ $s->id }}">
                                                                        <input
                                                                            type="checkbox"
                                                                            name="sent[]"
                                                                            value="{{ $s->id }}"
                                                                            @checked($s->notified_at)
                                                                            class="h-4 w-4 cursor-pointer align-middle"
                                                                        >
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>

                                                <div class="mt-4 flex justify-end">
                                                    <button type="submit" class="primary-button">
                                                        @lang('announce::app.admin.save')
                                                    </button>
                                                </div>
                                            </form>
                                        </x-slot>
                                    </x-admin::modal>
                                @else
                                    <span class="text-gray-600 dark:text-gray-300">
                                        @lang('announce::app.admin.subscribed'): <b>{{ $card['total'] }}</b>
                                    </span>
                                @endif

                                <span class="text-gray-600 dark:text-gray-300">
                                    @lang('announce::app.admin.new'): <b>{{ $card['pending'] }}</b>
                                </span>
                            </div>

                            @if ($card['last'])
                                @php $st = $statusMap[$card['last']->status] ?? ['label' => $card['last']->status, 'color' => '#6b7280']; @endphp
                                <p class="mt-2 text-xs" style="color:{{ $st['color'] }}">
                                    @lang('announce::app.admin.last_campaign'): {{ $st['label'] }}
                                    ({{ $card['last']->sent_count }}/{{ $card['last']->total_recipients }})
                                    · {{ \Illuminate\Support\Carbon::parse($card['last']->updated_at)->format('d.m.Y H:i') }}
                                </p>
                            @endif
                        </div>
                    </div>

                    <div class="mt-4 flex justify-end">
                        <x-admin::modal ref="sendModal{{ $product->id }}">
                            <x-slot:toggle>
                                <button type="button" class="primary-button">
                                    @lang('announce::app.admin.compose')
                                </button>
                            </x-slot>

                            <x-slot:header>
                                <p class="text-lg font-bold text-gray-800 dark:text-white">
                                    @lang('announce::app.admin.modal_send_title', ['name' => $card['name']])
                                </p>
                            </x-slot>

                            <x-slot:content>
                                <form method="POST" action="{{ route('announce.admin.send') }}">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $product->id }}">

                                    <div class="mb-4 rounded-md bg-gray-50 px-3 py-2 text-sm text-gray-600 dark:bg-gray-950 dark:text-gray-300">
                                        @lang('announce::app.admin.recipients', ['count' => $card['pending']])
                                        @if ($card['total'] > $card['pending'])
                                            @lang('announce::app.admin.also_sent', ['count' => $card['total'] - $card['pending']])
                                        @endif
                                    </div>

                                    <label class="mb-1 block text-sm font-medium text-gray-800 dark:text-white">
                                        @lang('announce::app.admin.subject')
                                    </label>
                                    <input
                                        type="text"
                                        name="subject"
                                        value="{{ $card['default_subject'] }}"
                                        required
                                        maxlength="255"
                                        class="w-full rounded-md border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-800 focus:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-white"
                                    >

                                    <label class="mb-1 mt-4 block text-sm font-medium text-gray-800 dark:text-white">
                                        @lang('announce::app.admin.body')
                                    </label>
                                    <textarea
                                        name="body"
                                        rows="9"
                                        required
                                        maxlength="20000"
                                        class="w-full rounded-md border border-gray-300 bg-white px-3 py-2.5 text-sm leading-relaxed text-gray-800 focus:border-gray-400 dark:border-gray-800 dark:bg-gray-900 dark:text-white"
                                    >{{ $card['default_body'] }}</textarea>
                                    <p class="mt-1 text-xs text-gray-400">
                                        @lang('announce::app.admin.body_hint')
                                    </p>

                                    <div class="mt-5 flex justify-end gap-2.5">
                                        <button
                                            type="submit"
                                            class="primary-button"
                                            @if ($card['pending'] === 0) disabled style="opacity:.5;cursor:not-allowed" @endif
                                        >
                                            @lang('announce::app.admin.send_btn', ['count' => $card['pending']])
                                        </button>
                                    </div>
                                </form>
                            </x-slot>
                        </x-admin::modal>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($hasActive)
        @push('scripts')
            <script>
                setTimeout(function () { window.location.reload(); }, 6000);
            </script>
        @endpush
    @endif
</x-admin::layouts>
