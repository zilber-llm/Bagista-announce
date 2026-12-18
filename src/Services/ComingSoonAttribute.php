<?php

namespace Norea\Announce\Services;

use Webkul\Attribute\Repositories\AttributeGroupRepository;
use Webkul\Attribute\Repositories\AttributeRepository;

class ComingSoonAttribute
{
    public function __construct(
        protected AttributeRepository $attributes,
        protected AttributeGroupRepository $groups,
    ) {}

    /** Repair metadata without touching product values or product status. */
    public function install(): void
    {
        $code = config('announce.attribute-code', 'coming_soon');
        $data = [
            'code' => $code, 'admin_name' => 'Coming soon', 'type' => 'boolean',
            'default_value' => '0', 'is_user_defined' => 1, 'is_required' => 0,
            'is_unique' => 0, 'is_configurable' => 0, 'is_filterable' => 0,
            'is_visible_on_front' => 0, 'is_comparable' => 0,
            'value_per_locale' => 0, 'value_per_channel' => 0,
        ];

        foreach (array_keys(config('announce.locales')) as $locale) {
            $data[$locale] = ['name' => trans('announce::app.shop.soon-badge', [], $locale)];
        }

        $attribute = $this->attributes->findOneByField('code', $code);
        $attribute = $attribute
            ? $this->attributes->update($data, $attribute->id)
            : $this->attributes->create($data);

        $featured = $this->attributes->findOneByField('code', 'featured');

        if (! $featured) {
            throw new \RuntimeException('Bagisto featured attribute is missing; seed Bagisto before installing Announce.');
        }

        foreach ($this->groups->all() as $group) {
            if ($group->custom_attributes()->where('attributes.id', $featured->id)->reorder()->exists()) {
                $group->custom_attributes()->syncWithoutDetaching([$attribute->id => ['position' => 100]]);
            }
        }
    }
}
