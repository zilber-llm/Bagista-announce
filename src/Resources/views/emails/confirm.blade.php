@component('shop::emails.layout')
    <p>@lang('announce::app.mail.confirm-text')</p>
    <p><a href="{{ $confirmUrl }}">@lang('announce::app.mail.confirm-button')</a></p>
    <p><a href="{{ $unsubscribeUrl }}">@lang('announce::app.mail.unsubscribe')</a></p>
@endcomponent
