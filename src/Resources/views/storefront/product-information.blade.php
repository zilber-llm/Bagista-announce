<div class="container px-15 max-1180:px-0">
    <div class="mt-12 flex gap-9 max-1180:flex-wrap max-lg:mt-0 max-sm:gap-y-4">
        <!-- Gallery Blade Inclusion -->
        @include('shop::products.view.gallery')

        <!-- Details -->
        <div
            class="relative max-w-147.5 max-1180:w-full max-1180:max-w-full max-1180:px-5 max-sm:px-4"
            @if ($announceComingSoon) data-announce-product-information @endif
        >
            {!! view_render_event('bagisto.shop.products.name.before', ['product' => $product]) !!}

            <div class="flex justify-between gap-4">
                <h1 class="wrap-anywhere text-3xl font-medium max-sm:text-xl" v-pre>
                    {{ $product->name }}
                </h1>

                @if (core()->getConfigData('customer.settings.wishlist.wishlist_option'))
                    <div
                        class="max-sm:min-h-7 max-sm:min-w-7 flex max-h-11.5 min-h-11.5 min-w-11.5 cursor-pointer items-center justify-center rounded-full border bg-white text-2xl transition-all hover:opacity-80 max-sm:max-h-7 max-sm:text-base"
                        role="button"
                        aria-label="@lang('shop::app.products.view.add-to-wishlist')"
                        tabindex="0"
                        :class="isWishlist ? 'icon-heart-fill text-red-600' : 'icon-heart'"
                        @click="addToWishlist"
                    >
                    </div>
                @endif
            </div>

            {!! view_render_event('bagisto.shop.products.name.after', ['product' => $product]) !!}

            <!-- Rating -->
            {!! view_render_event('bagisto.shop.products.rating.before', ['product' => $product]) !!}

            @if ($totalRatings = $reviewHelper->getTotalFeedback($product))
                <!-- Scroll To Reviews Section and Activate Reviews Tab -->
                <div
                    class="mt-1 w-max cursor-pointer max-sm:mt-1.5"
                    role="button"
                    tabindex="0"
                    @click="scrollToReview"
                >
                    <x-shop::products.ratings
                        class="transition-all hover:border-gray-400 max-sm:px-3 max-sm:py-1"
                        :average="$avgRatings"
                        :total="$totalRatings"
                        ::rating="true"
                    />
                </div>
            @endif

            {!! view_render_event('bagisto.shop.products.rating.after', ['product' => $product]) !!}

            @unless ($announceComingSoon)
                <!-- Pricing -->
                {!! view_render_event('bagisto.shop.products.price.before', ['product' => $product]) !!}

                <p class="mt-5.5 flex items-center gap-2.5 text-2xl font-medium! max-sm:mt-2 max-sm:gap-x-2.5 max-sm:gap-y-0 max-sm:text-lg">
                    {!! $product->getTypeInstance()->getPriceHtml() !!}
                </p>

                @if (\Webkul\Tax\Facades\Tax::isInclusiveTaxProductPrices())
                    <span class="text-sm font-normal text-zinc-500 max-sm:text-xs">
                        (@lang('shop::app.products.view.tax-inclusive'))
                    </span>
                @endif

                @if (count($product->getTypeInstance()->getCustomerGroupPricingOffers()))
                    <div class="mt-2.5 grid gap-1.5">
                        @foreach ($product->getTypeInstance()->getCustomerGroupPricingOffers() as $offer)
                            <p class="text-zinc-500 [&>*]:text-black">
                                {!! $offer !!}
                            </p>
                        @endforeach
                    </div>
                @endif

                {!! view_render_event('bagisto.shop.products.price.after', ['product' => $product]) !!}

                {!! app(\Webkul\Omnibus\Services\OmnibusPriceManager::class)->getOmnibusPriceHtml($product) !!}
            @endunless

            {!! view_render_event('bagisto.shop.products.short_description.before', ['product' => $product]) !!}

            <p class="mt-6 text-lg text-zinc-500 max-sm:mt-1.5 max-sm:text-sm">
                {!! $product->short_description !!}
            </p>

            {!! view_render_event('bagisto.shop.products.short_description.after', ['product' => $product]) !!}

            @unless ($announceComingSoon)
                @include('shop::products.view.types.simple')

                @include('shop::products.view.types.configurable')

                @include('shop::products.view.types.grouped')

                @include('shop::products.view.types.bundle')

                @include('shop::products.view.types.downloadable')

                @include('shop::products.view.types.booking')

                <!-- Product Actions and Quantity Box -->
                <div class="mt-8 flex max-w-117.5 gap-4 max-sm:mt-4 max-sm:flex-wrap">

                    {!! view_render_event('bagisto.shop.products.view.quantity.before', ['product' => $product]) !!}

                    @if ($product->getTypeInstance()->showQuantityBox())
                        <x-shop::quantity-changer
                            name="quantity"
                            value="1"
                            class="gap-x-4 rounded-xl px-7 py-4 max-md:py-3 max-sm:gap-x-5 max-sm:rounded-lg max-sm:px-4 max-sm:py-1.5"
                        />
                    @endif

                    {!! view_render_event('bagisto.shop.products.view.quantity.after', ['product' => $product]) !!}

                    @if (core()->getConfigData('sales.checkout.shopping_cart.cart_page'))
                        <!-- Add To Cart Button -->
                        {!! view_render_event('bagisto.shop.products.view.add_to_cart.before', ['product' => $product]) !!}

                        <x-shop::button
                            type="submit"
                            class="secondary-button w-full max-w-full max-sm:max-w-none! max-sm:w-auto! max-md:py-3 max-sm:rounded-lg max-sm:py-1.5"
                            button-type="secondary-button"
                            :loading="false"
                            :title="trans('shop::app.products.view.add-to-cart')"
                            :disabled="! $product->isSaleable(1)"
                            ::loading="isStoring.addToCart"
                            ::disabled="isStoring.addToCart"
                            @click="is_buy_now=0;"
                        />

                        {!! view_render_event('bagisto.shop.products.view.add_to_cart.after', ['product' => $product]) !!}
                    @else
                        <button
                            type="button"
                            class="secondary-button w-full max-w-full max-sm:max-w-none! max-sm:w-auto! max-md:py-3 max-sm:rounded-lg max-sm:py-1.5"
                            @click="$refs.contactUsModal.open()"
                        >
                            @lang('shop::app.components.layouts.footer.contact-us')
                        </button>
                    @endif
                </div>

                <!-- Buy Now Button -->
                @if (core()->getConfigData('sales.checkout.shopping_cart.cart_page'))
                    {!! view_render_event('bagisto.shop.products.view.buy_now.before', ['product' => $product]) !!}

                    @if (core()->getConfigData('catalog.products.product_view_page.buy_now_button_display'))
                        <x-shop::button
                            type="submit"
                            class="primary-button mt-5 w-full max-w-117.5 max-md:py-3 max-sm:mt-3 max-sm:rounded-lg max-sm:py-1.5"
                            button-type="primary-button"
                            :title="trans('shop::app.products.view.buy-now')"
                            :disabled="! $product->isSaleable(1)"
                            ::loading="isStoring.buyNow"
                            @click="is_buy_now=1;"
                            ::disabled="isStoring.buyNow"
                        />
                    @endif

                    {!! view_render_event('bagisto.shop.products.view.buy_now.after', ['product' => $product]) !!}
                @endif
            @else
                <div class="mt-8 w-full max-w-117.5 max-sm:mt-4" data-announce-notify-slot>
                    {!! view_render_event('norea.announce.shop.product-information', ['product' => $product]) !!}
                </div>
            @endunless

            {!! view_render_event('bagisto.shop.products.view.additional_actions.before', ['product' => $product]) !!}

            <!-- Share Buttons -->
            <div class="mt-10 flex gap-9 max-md:mt-4 max-md:flex-wrap max-sm:justify-center max-sm:gap-3">
                {!! view_render_event('bagisto.shop.products.view.compare.before', ['product' => $product]) !!}

                <div
                    class="flex cursor-pointer items-center justify-center gap-2.5 max-sm:gap-1.5 max-sm:text-base"
                    role="button"
                    tabindex="0"
                    @click="is_buy_now=0; addToCompare({{ $product->id }})"
                >
                    @if (core()->getConfigData('catalog.products.settings.compare_option'))
                        <span
                            class="icon-compare text-2xl"
                            role="presentation"
                        ></span>

                        @lang('shop::app.products.view.compare')
                    @endif
                </div>

                {!! view_render_event('bagisto.shop.products.view.compare.after', ['product' => $product]) !!}
            </div>

            {!! view_render_event('bagisto.shop.products.view.additional_actions.after', ['product' => $product]) !!}
        </div>
    </div>
</div>
