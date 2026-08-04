@component('shop::emails.layout')
    @if (! empty($bodyHtml))
        <div style="font-size: 16px; color: #5E5E5E; line-height: 24px;">
            {!! $bodyHtml !!}
        </div>
    @else
        <div style="margin-bottom: 24px;">
            <span style="font-size: 22px; font-weight: 600; color: #121A26;">
                @lang('announce::app.mail.title', ['name' => $product->name])
            </span>
        </div>

        <p style="font-size: 16px; color: #5E5E5E; line-height: 24px;">
            @lang('announce::app.mail.text')
        </p>
    @endif

    <div style="margin-top: 28px;">
        <a
            href="{{ url($product->url_key) }}"
            style="display: inline-block; background: #b5623e; color: #ffffff; text-decoration: none; font-size: 16px; font-weight: 600; padding: 14px 28px; border-radius: 10px;"
        >
            @lang('announce::app.mail.button')
        </a>
    </div>
@endcomponent
