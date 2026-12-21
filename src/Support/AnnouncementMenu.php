<?php

namespace Norea\Announce\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Webkul\Core\Menu;
use Webkul\Core\Menu\MenuItem;

class AnnouncementMenu extends Menu
{
    /** Null defers to Bagisto; an empty key means the current route matches no granted menu item. */
    protected ?string $announcementCurrentKey = null;

    /** Include structural parents without granting their routes to leaf-only roles. */
    public function getItems(?string $area = null): Collection
    {
        $this->announcementCurrentKey = null;

        if (
            $area !== self::ADMIN
            || ! bouncer()->hasPermission('marketing.announcements')
            || bouncer()->hasPermission('marketing')
        ) {
            return parent::getItems($area);
        }

        $config = collect(config('menu.admin'))->keyBy('key');
        $selected = $config->filter(fn ($item) => bouncer()->hasPermission($item['key']));

        $route = request()->route()?->getName() ?? '';
        $this->announcementCurrentKey = $selected->filter(function (array $item) use ($route) {
            $section = Str::beforeLast($item['route'], '.index');

            return $route === $item['route'] || str_starts_with($route, $section.'.');
        })->sortByDesc(fn (array $item) => strlen($item['route']))->keys()->first() ?? '';

        foreach ($selected->keys() as $key) {
            while (str_contains($key, '.')) {
                $key = Str::beforeLast($key, '.');

                if ($config->has($key)) {
                    $selected->put($key, $config->get($key));
                }
            }
        }

        return $this->buildItems($selected, '');
    }

    public function getCurrentKey(): string
    {
        return $this->announcementCurrentKey ?? parent::getCurrentKey();
    }

    public function getCurrentActiveMenu(?string $area = null): ?MenuItem
    {
        $items = $this->getItems($area);

        if ($this->announcementCurrentKey === null) {
            return parent::getCurrentActiveMenu($area);
        }

        $key = implode('.', array_slice(explode('.', $this->announcementCurrentKey), 0, 2));

        foreach ($items as $item) {
            if ($item->key === $key) {
                return $item;
            }

            if ($tab = $item->getChildren()->firstWhere('key', $key)) {
                return $tab;
            }
        }

        return null;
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
