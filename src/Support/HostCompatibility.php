<?php

namespace Norea\Announce\Support;

use Webkul\Core\Core;

final class HostCompatibility
{
    /** Bagisto's core()->version() returns this vendor constant. Avoid resolving the container during register(). */
    public const SUPPORTED = '2.5.1';

    public static function version(): ?string
    {
        $constant = Core::class.'::BAGISTO_VERSION';

        return defined($constant) && is_string(constant($constant)) ? constant($constant) : null;
    }

    public static function supported(): bool
    {
        return self::version() === self::SUPPORTED;
    }
}
