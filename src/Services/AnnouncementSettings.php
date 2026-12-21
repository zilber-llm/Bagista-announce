<?php

namespace Norea\Announce\Services;

class AnnouncementSettings
{
    /** Keep legacy installations enabled until the merchant opts out. */
    public function enabled(): bool
    {
        return (bool) ($this->value('enabled') ?? true);
    }

    /** Return the storefront title in its selected locale. */
    public function title(): string
    {
        return $this->text('title', 'announce::app.shop.soon-badge');
    }

    /** Return the storefront form description as plain text. */
    public function description(): string
    {
        return $this->text('description', 'announce::app.shop.soon-text');
    }

    /** Return the storefront submit button label. */
    public function button(): string
    {
        return $this->text('button', 'announce::app.shop.soon-button');
    }

    /** Require an explicit action only when configured by the merchant. */
    public function consentRequired(): bool
    {
        return (bool) ($this->value('consent_required') ?? false);
    }

    /** Return the storefront consent checkbox label as plain text. */
    public function consentLabel(): string
    {
        return $this->text('consent_label', 'announce::settings.consent-label');
    }

    /** Read the actual storefront channel, never a request-supplied channel selection. */
    protected function value(string $key): mixed
    {
        return core()->getConfigData('general.announce.settings.'.$key, core()->getCurrentChannelCode(), app()->getLocale());
    }

    /** Use module translations when custom copy is blank or absent. */
    protected function text(string $key, string $fallback): string
    {
        $value = trim((string) $this->value($key));

        return $value !== '' ? $value : trans($fallback);
    }
}
