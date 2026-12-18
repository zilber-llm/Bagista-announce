<v-announce-notify :product-id="{{ $product->id }}"></v-announce-notify>

@pushOnce('scripts')
    <script type="text/x-template" id="v-announce-notify-template">
        <div class="my-6 rounded border p-4">
            <p class="mb-4">@lang('announce::app.shop.soon-text')</p>
            <form @submit.prevent.stop="subscribe" class="flex flex-wrap gap-3">
                <label for="announce-email">@lang('announce::app.shop.soon-placeholder')</label>
                <input id="announce-email" type="email" v-model="email" required maxlength="255" autocomplete="email" class="rounded border p-2">
                <button type="submit" :disabled="busy" class="primary-button">@lang('announce::app.shop.soon-button')</button>
            </form>
            <p role="status" aria-live="polite">@{{ message }}</p>
        </div>
    </script>
    <script type="module">
        app.component('v-announce-notify', {
            template: '#v-announce-notify-template',
            props: ['productId'],
            data() { return { email: '', busy: false, message: '' }; },
            methods: {
                subscribe() {
                    this.busy = true;
                    this.$axios.post(@json(route('shop.announce.notify')), { product_id: this.productId, email: this.email })
                        .then(({ data }) => { this.message = data.message; })
                        .catch(({ response }) => { this.message = response?.data?.message || @json(trans('announce::app.shop.soon-error')); })
                        .finally(() => { this.busy = false; });
                }
            }
        });
    </script>
@endPushOnce
