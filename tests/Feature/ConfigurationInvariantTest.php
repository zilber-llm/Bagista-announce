<?php

use Illuminate\Support\Facades\DB;
use Norea\Announce\Tests\TestCase;

uses(TestCase::class);

it('enforces every declared merchant field type and bound at the native server entry point', function () {
    $this->loginAsAdmin();
    $groups = collect(config('core'))->filter(fn ($row) => str_starts_with((string) ($row['name'] ?? ''), 'announce::') && ! empty($row['fields']));
    expect($groups)->not->toBeEmpty();
    $channel = core()->getCurrentChannelCode();
    $locale = core()->getDefaultLocaleCodeFromDefaultChannel();
    $covered = 0;

    foreach ($groups as $group) {
        $route = route('admin.configuration.store', array_slice(explode('.', $group['key']), 0, 2));
        foreach ($group['fields'] as $field) {
            $code = $group['key'].'.'.$field['name'];
            $row = ['code' => $code];
            if (! empty($field['channel_based'])) {
                $row['channel_code'] = $channel;
            }
            if (! empty($field['locale_based'])) {
                $row['locale_code'] = $locale;
            }
            $data = ['channel' => $channel, 'locale' => $locale];
            if ($field['type'] === 'boolean') {
                $valid = ['0', '1'];
                $invalid = ['2', '-1', ['1']];
            } else {
                expect(in_array($field['type'], ['text', 'textarea'], true))->toBeTrue('New config type requires a boundary strategy: '.$field['type']);
                expect(preg_match('/(?:^|\|)max:(\d+)(?:\||$)/', $field['validation'] ?? '', $limit))->toBe(1, 'Missing bounded validation '.$code);
                $max = (int) $limit[1];
                $valid = ['a', str_repeat('字', max(1, $max - 1)), str_repeat('字', $max)];
                $invalid = [str_repeat('字', $max + 1), ['not a scalar'], 42];
            }
            foreach ($valid as $legal) {
                data_set($data, $code, $legal);
                $this->postJson($route, $data)->assertRedirect();
                $this->assertDatabaseHas('core_config', $row + ['value' => $legal]);
            }
            $before = DB::table('core_config')->where($row)->pluck('value')->all();
            foreach ($invalid as $bad) {
                data_set($data, $code, $bad);
                expect($this->postJson($route, $data)->status())->toBe(422, 'Invalid '.get_debug_type($bad).' for '.$code);
                expect(DB::table('core_config')->where($row)->pluck('value')->all())->toBe($before);
            }
            $covered++;
        }
    }

    expect($covered)->toBeGreaterThan(0);
});
