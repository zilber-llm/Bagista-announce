<?php

namespace Norea\Announce\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ScopeAnnouncementMenu
{
    /** Keep the native menu tree well formed for legacy roles with a child-only grant. */
    public function handle(Request $request, Closure $next): Response
    {
        if (
            ! auth('admin')->check()
            || ! bouncer()->hasPermission('marketing.announcements')
            || bouncer()->hasPermission('marketing')
        ) {
            return $next($request);
        }

        $menu = config('menu.admin', []);
        config(['menu.admin' => array_values(array_filter($menu, static fn (array $item): bool => $item['key'] !== 'marketing.announcements'))]);

        try {
            return $next($request);
        } finally {
            config(['menu.admin' => $menu]);
        }
    }
}
