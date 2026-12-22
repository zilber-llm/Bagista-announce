@php
    $announceSettings = app(\Norea\Announce\Services\AnnouncementSettings::class);
@endphp

<v-announce-notify :product-id="{{ $product->id }}"></v-announce-notify>

@pushOnce('styles')
    <style>
        .announce-notify-panel {
            box-sizing: border-box;
            width: 100%;
            min-width: 0;
            border: 1px solid #e4e4e7;
            border-radius: .75rem;
            padding: clamp(.75rem, 3vw, 1rem);
            overflow-wrap: anywhere;
        }

        .announce-notify-panel form { min-width: 0; }

        .announce-notify-fields {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr));
            align-items: end;
            gap: .75rem;
        }

        .announce-notify-email { display: grid; min-width: 0; gap: .375rem; }

        .announce-notify-email input {
            box-sizing: border-box;
            width: 100%;
            min-width: 0;
            min-height: 2.75rem;
        }

        .announce-notify-panel .announce-notify-submit {
            max-width: 100%;
            min-width: 0;
            min-height: 2.75rem;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .announce-notify-consent {
            display: flex;
            align-items: flex-start;
            gap: .5rem;
            margin-top: .75rem;
        }

        .announce-notify-consent input { flex: 0 0 auto; margin-top: .2em; }

        @media (max-width: 639px) {
            .announce-notify-fields { grid-template-columns: minmax(0, 1fr); }
            .announce-notify-panel .announce-notify-submit { width: 100%; }
        }
    </style>
@endPushOnce

@pushOnce('scripts')
    <script type="text/x-template" id="v-announce-notify-template">
        <section class="announce-notify-panel" :aria-labelledby="'announce-title-' + productId">
            <h2 :id="'announce-title-' + productId" class="mb-2 text-lg font-medium"><span v-pre>{{ $announceSettings->title() }}</span></h2>
            <p class="mb-4 text-sm" v-pre>{{ $announceSettings->description() }}</p>

            <form @submit.prevent.stop="subscribe">
                <div class="announce-notify-fields">
                    <label class="announce-notify-email">
                        <span v-pre>{{ trans('announce::app.shop.soon-placeholder') }}</span>
                        <input type="email" v-model="email" required maxlength="255" autocomplete="email" class="rounded border p-2">
                    </label>

                    <button type="submit" :disabled="busy" class="announce-notify-submit primary-button"><span v-pre>{{ $announceSettings->button() }}</span></button>
                </div>

                @if ($announceSettings->consentRequired())
                    <label class="announce-notify-consent text-sm">
                        <input type="checkbox" v-model="consent" required>
                        <span v-pre>{{ $announceSettings->consentLabel() }}</span>
                    </label>
                @endif
            </form>

            <p class="mt-2 text-sm" role="status" aria-live="polite">@{{ message }}</p>
        </section>
    </script>

    <script type="module">
        app.component('v-announce-notify', {
            template: '#v-announce-notify-template',
            props: ['productId'],
            data() { return { email: '', consent: false, busy: false, message: '' }; },
            methods: {
                subscribe() {
                    if (this.busy) return;

                    this.busy = true;
                    const payload = { product_id: this.productId, email: this.email };
                    if (this.consent) payload.consent = true;

                    this.$axios.post(@json(route('shop.announce.notify')), payload)
                        .then(({ data }) => { this.message = data.message; })
                        .catch(({ response }) => { this.message = response?.data?.message || @json(trans('announce::app.shop.soon-error')); })
                        .finally(() => { this.busy = false; });
                }
            }
        });
    </script>
@endPushOnce
