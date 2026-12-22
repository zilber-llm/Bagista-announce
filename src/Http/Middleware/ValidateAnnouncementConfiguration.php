<?php

namespace Norea\Announce\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ValidateAnnouncementConfiguration
{
    /** Enforce server-only scalar types for the extension's native configuration fields. */
    public function handle(Request $request, Closure $next): Response
    {
        $rules = [];

        foreach (config('core', []) as $group) {
            if (! str_starts_with((string) ($group['name'] ?? ''), 'announce::')) {
                continue;
            }

            foreach ($group['fields'] ?? [] as $field) {
                if (in_array($field['type'], ['text', 'textarea'], true)) {
                    $key = $group['key'].'.'.$field['name'];
                    $rules[$key] = ['sometimes', 'nullable', 'string'];
                }
            }
        }

        $request->validate($rules);

        return $next($request);
    }
}
