<x-admin::layouts>
    <x-slot:title>@lang('announce::app.admin.subs-open')</x-slot>
    <h1 class="text-xl font-bold">@lang('announce::app.admin.subs-open')</h1>
    <x-admin::datagrid :src="route('admin.marketing.announcements.subscribers', $product)" />
    <p class="my-4">@lang('announce::app.admin.subs-hint')</p>
    @if ($subscriber)
        <p>{{ $subscriber->email }}</p>
        <x-admin::form :action="route('admin.marketing.announcements.subscribers.update')">
            <input type="hidden" name="product_id" value="{{ $product }}">
            <input type="hidden" name="ids[]" value="{{ $subscriber->id }}">
            <x-admin::form.control-group>
                <x-admin::form.control-group.label>@lang('announce::app.admin.col-sent')</x-admin::form.control-group.label>
                <x-admin::form.control-group.control type="checkbox" name="sent[]" id="subscriber-sent" for="subscriber-sent" :value="$subscriber->id" :checked="(bool) $subscriber->notified_at" />
                <x-admin::form.control-group.error control-name="sent" />
            </x-admin::form.control-group>
            <button class="primary-button">@lang('announce::app.admin.save')</button>
        </x-admin::form>
    @endif
</x-admin::layouts>
