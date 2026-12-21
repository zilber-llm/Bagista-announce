<?php

return [
    [
        'key' => 'general.announce',
        'name' => 'announce::settings.title',
        'info' => 'announce::settings.info',
        'icon' => 'settings/store.svg',
        'sort' => 80,
    ], [
        'key' => 'general.announce.settings',
        'name' => 'announce::settings.form',
        'info' => 'announce::settings.form-info',
        'sort' => 1,
        'fields' => [
            [
                'name' => 'enabled',
                'title' => 'announce::settings.enabled',
                'type' => 'boolean',
                'default' => 1,
                'channel_based' => true,
            ], [
                'name' => 'title',
                'title' => 'announce::settings.form-title',
                'type' => 'text',
                'validation' => 'nullable|string|max:120',
                'locale_based' => true,
                'channel_based' => true,
            ], [
                'name' => 'description',
                'title' => 'announce::settings.description',
                'type' => 'textarea',
                'validation' => 'nullable|string|max:500',
                'locale_based' => true,
                'channel_based' => true,
            ], [
                'name' => 'button',
                'title' => 'announce::settings.button',
                'type' => 'text',
                'validation' => 'nullable|string|max:60',
                'locale_based' => true,
                'channel_based' => true,
            ], [
                'name' => 'consent_required',
                'title' => 'announce::settings.consent-required',
                'type' => 'boolean',
                'default' => 0,
                'channel_based' => true,
            ], [
                'name' => 'consent_label',
                'title' => 'announce::settings.consent-label-title',
                'type' => 'text',
                'validation' => 'nullable|string|max:300',
                'locale_based' => true,
                'channel_based' => true,
            ],
        ],
    ],
];
