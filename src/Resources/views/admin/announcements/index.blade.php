<x-admin::layouts>
    <x-slot:title>@lang('announce::app.admin.title')</x-slot>
    <h1 class="text-xl font-bold">@lang('announce::app.admin.heading')</h1>
    <p class="my-4">@lang('announce::app.admin.transport-status')</p>

    @forelse ($cards as $card)
        <section class="my-4 rounded border p-4">
            <h2 class="text-lg font-bold">{{ $card['product']->name ?: $card['product']->sku }}</h2>
            <p>@lang('announce::app.admin.recipients', ['count' => $card['pending']])</p>
            <a class="text-blue-600" href="{{ route('admin.marketing.announcements.subscribers', $card['product']->id) }}">@lang('announce::app.admin.subs-open')</a>
            @if ($last = $card['last'])
                <p>@lang('announce::app.admin.last-campaign'): {{ trans('announce::app.admin.status.'.$last->status) }} ({{ $last->sent_count }}/{{ $last->total_recipients }}) · {{ core()->formatDate($last->updated_at) }}</p>
            @endif
            <x-admin::form :action="route('admin.marketing.announcements.send')">
                <input type="hidden" name="product_id" value="{{ $card['product']->id }}">
                <x-admin::form.control-group>
                    <x-admin::form.control-group.label>@lang('announce::app.admin.subject')</x-admin::form.control-group.label>
                    <x-admin::form.control-group.control type="text" name="subject" rules="required|max:255" :label="trans('announce::app.admin.subject')" />
                    <x-admin::form.control-group.error control-name="subject" />
                </x-admin::form.control-group>
                <x-admin::form.control-group>
                    <x-admin::form.control-group.label>@lang('announce::app.admin.body')</x-admin::form.control-group.label>
                    <x-admin::form.control-group.control type="textarea" name="body" rules="required|max:20000" :label="trans('announce::app.admin.body')" />
                    <x-admin::form.control-group.error control-name="body" />
                </x-admin::form.control-group>
                <button class="primary-button" @disabled(! $card['pending'] || $card['last']?->active_product_id)>@lang('announce::app.admin.send-btn', ['count' => $card['pending']])</button>
            </x-admin::form>
        </section>
    @empty
        <p>@lang('announce::app.admin.empty')</p>
    @endforelse
    <div>{{ $cards->links() }}</div>
</x-admin::layouts>
