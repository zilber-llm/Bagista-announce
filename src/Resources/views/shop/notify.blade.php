{{--
    Coming-soon "notify me" form.

    Drop this into the storefront product page, e.g. inside
    packages/Webkul/Shop/.../products/view.blade.php near the add-to-cart
    button (see the package README). It renders nothing unless the product is
    flagged "coming soon", so it is safe to include unconditionally.

    Requires: $product in scope.
--}}
@php
    $announceCode = config('announce.attribute_code', 'coming_soon');
    $isComingSoon = (bool) ($product->{$announceCode} ?? false);
@endphp

@if ($isComingSoon)
    <div
        id="announce-notify"
        class="mt-8 max-w-[470px] rounded-2xl border border-zinc-200 p-6 max-sm:mt-4 max-sm:p-4"
        data-product="{{ $product->id }}"
        data-url="{{ route('announce.notify') }}"
    >
        <span class="mb-3 inline-block rounded-full bg-amber-100 px-3 py-1 text-xs font-semibold text-amber-700">
            @lang('announce::app.shop.soon_badge')
        </span>

        <p class="mb-4 text-base text-zinc-600 max-sm:text-sm">
            @lang('announce::app.shop.soon_text')
        </p>

        <div id="announce-notify-form" class="flex gap-3 max-sm:flex-col">
            <input
                id="announce-notify-email"
                type="email"
                required
                placeholder="@lang('announce::app.shop.soon_placeholder')"
                class="w-full rounded-xl border border-zinc-300 px-4 py-3 text-base outline-none max-sm:py-2.5"
            >

            <button
                id="announce-notify-btn"
                type="button"
                class="primary-button whitespace-nowrap rounded-xl px-7 py-3 text-center text-base max-sm:py-2.5"
            >
                @lang('announce::app.shop.soon_button')
            </button>
        </div>

        <p id="announce-notify-done" class="mt-3 hidden text-base font-medium text-green-700">
            @lang('announce::app.shop.soon_done')
        </p>

        <p id="announce-notify-error" class="mt-3 hidden text-sm text-red-600"></p>
    </div>

    @push('scripts')
        <script>
            (function () {
                var invalidMsg = @json(__('announce::app.shop.soon_invalid'));
                var errorMsg   = @json(__('announce::app.shop.soon_error'));
                var emailRe = /^[^@\s]+@[^@\s]+\.[^@\s]+$/;

                document.addEventListener('click', function (e) {
                    var btn = e.target.closest('#announce-notify-btn');
                    if (! btn) return;

                    var box   = document.getElementById('announce-notify');
                    var email = document.getElementById('announce-notify-email');
                    var form  = document.getElementById('announce-notify-form');
                    var done  = document.getElementById('announce-notify-done');
                    var err   = document.getElementById('announce-notify-error');
                    if (! box || ! email) return;

                    var val = (email.value || '').trim();
                    err.classList.add('hidden');

                    if (! emailRe.test(val)) {
                        err.textContent = invalidMsg;
                        err.classList.remove('hidden');
                        return;
                    }

                    btn.disabled = true;

                    fetch(box.dataset.url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ product_id: box.dataset.product, email: val })
                    })
                    .then(function (r) { return r.ok ? r.json() : Promise.reject(); })
                    .then(function (d) {
                        if (d && d.success) {
                            form.classList.add('hidden');
                            done.classList.remove('hidden');
                        } else {
                            throw new Error();
                        }
                    })
                    .catch(function () {
                        err.textContent = errorMsg;
                        err.classList.remove('hidden');
                        btn.disabled = false;
                    });
                });
            })();
        </script>
    @endpush
@endif
