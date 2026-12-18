<?php

namespace Norea\Announce\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Webkul\Core\Menu;
use Webkul\Core\Menu\MenuItem;

/** Supply structural parents when a role grants only the announcement leaf. */
class AnnouncementMenu extends Menu
{
    protected ?string $announcementCurrentKey = null;

    public function getItems(?string $area = null): Collection
    {
        if ($area !== self::ADMIN || ! bouncer()->hasPermission('marketing.announcements') || bouncer()->hasPermission('marketing')) {
            return parent::getItems($area);
        }

        $config = collect(config('menu.admin'))->keyBy('key');
        $selected = $config->filter(fn ($item) => bouncer()->hasPermission($item['key']));

        foreach ($selected->keys() as $key) {
            while (str_contains($key, '.')) {
                $key = Str::beforeLast($key, '.');

                if ($config->has($key)) {
                    $selected->put($key, $config->get($key));
                }
            }
        }

        $this->announcementCurrentKey = 'marketing.announcements';

        return $this->buildItems($selected, '');
    }

    public function getCurrentKey(): string
    {
        return $this->announcementCurrentKey ?? parent::getCurrentKey();
    }

    protected function buildItems(Collection $items, string $parent): Collection
    {
        return $items->filter(function ($item) use ($parent) {
            $key = $item['key'];

            return (str_contains($key, '.') ? Str::beforeLast($key, '.') : '') === $parent;
        })->map(function ($item) use ($items) {
            $children = $this->buildItems($items, $item['key']);
            $route = ! bouncer()->hasPermission($item['key']) && $children->isNotEmpty()
                ? $children->first()->getRoute() : $item['route'];

            return new MenuItem(
                key: $item['key'], name: trans($item['name']), route: $route,
                sort: $item['sort'], icon: $item['icon'], children: $children,
            );
        })->sortBy(fn ($item) => $item->sort)->values();
    }
}
