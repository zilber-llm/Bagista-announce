@component('shop::emails.layout')
    <p>{!! nl2br(e($bodyText)) !!}</p>
    <p><a href="{{ url($product->url_key) }}">@lang('announce::app.mail.button')</a></p>
    <p><a href="{{ $unsubscribeUrl }}">@lang('announce::app.mail.unsubscribe')</a></p>
@endcomponent
