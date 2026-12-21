<div role="status" class="mx-4 my-3 rounded border border-amber-400 bg-amber-50 px-4 py-2 text-sm text-gray-800">
    {{ trans('announce::compatibility.unavailable', ['current' => $current ?? trans('announce::compatibility.unknown'), 'supported' => $supported]) }}
</div>
