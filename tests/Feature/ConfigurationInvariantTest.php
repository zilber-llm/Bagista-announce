<?php

use Illuminate\Support\Facades\DB;
use Norea\Announce\Tests\TestCase;

uses(TestCase::class);

it('enforces every declared bounded merchant text field at the native server entry point', function () {
    $this->loginAsAdmin();
    $groups = collect(config('core'))->filter(fn ($row) => str_starts_with((string) ($row['name'] ?? ''), 'announce::') && ! empty($row['fields']));
    expect($groups)->not->toBeEmpty();
    $channel = core()->getCurrentChannelCode();
    $locale = core()->getDefaultLocaleCodeFromDefaultChannel();
    $covered = 0;

    foreach ($groups as $group) {
        $route = route('admin.configuration.store', array_slice(explode('.', $group['key']), 0, 2));
        foreach ($group['fields'] as $field) {
            if (! in_array($field['type'], ['text', 'textarea'], true)) {
                expect($field['type'])->toBe('boolean', 'New config type requires a boundary strategy: '.$field['type']);

                continue;
            }

            $code = $group['key'].'.'.$field['name'];
            expect(preg_match('/(?:^|\|)max:(\d+)(?:\||$)/', $field['validation'] ?? '', $limit))->toBe(1, 'Missing bounded validation '.$code);
            $max = (int) $limit[1];
            $row = ['code' => $code];
            if (! empty($field['channel_based'])) {
                $row['channel_code'] = $channel;
            }
            if (! empty($field['locale_based'])) {
                $row['locale_code'] = $locale;
            }
            $data = ['channel' => $channel, 'locale' => $locale];
            $legal = str_repeat('a', $max);
            data_set($data, $code, $legal);
            $this->postJson($route, $data)->assertRedirect();
            $this->assertDatabaseHas('core_config', $row + ['value' => $legal]);
            $before = DB::table('core_config')->where($row)->pluck('value')->all();
            data_set($data, $code, $legal.'a');
            $this->postJson($route, $data)->assertUnprocessable();
            expect(DB::table('core_config')->where($row)->pluck('value')->all())->toBe($before);
            $covered++;
        }
    }

    expect($covered)->toBeGreaterThan(0);
});
