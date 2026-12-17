<?php

namespace Norea\Announce\DataGrids;

use Norea\Announce\Repositories\SubscriberRepository;
use Webkul\DataGrid\DataGrid;

class SubscriberDataGrid extends DataGrid
{
    public function prepareQueryBuilder()
    {
        return app(SubscriberRepository::class)->getModel()->newQuery()
            ->where('product_id', request()->route('product'))
            ->select(['id', 'email', 'created_at', 'confirmed_at', 'unsubscribed_at', 'notified_at'])->toBase();
    }

    public function prepareColumns(): void
    {
        $this->addColumn(['index' => 'id', 'label' => 'ID', 'type' => 'integer', 'sortable' => true]);
        $this->addColumn(['index' => 'email', 'label' => trans('announce::app.admin.col-email'), 'type' => 'string', 'searchable' => true]);

        foreach (['created_at' => 'col-date', 'confirmed_at' => 'confirmed', 'unsubscribed_at' => 'unsubscribed', 'notified_at' => 'col-sent'] as $index => $label) {
            $this->addColumn([
                'index' => $index, 'label' => trans('announce::app.admin.'.$label),
                'type' => 'datetime', 'sortable' => true,
                'closure' => fn ($row) => $row->{$index} ? core()->formatDate($row->{$index}) : '—',
            ]);
        }
    }

    public function prepareActions(): void
    {
        $this->addAction([
            'index' => 'edit', 'icon' => 'icon-edit',
            'title' => trans('announce::app.admin.save'), 'method' => 'GET',
            'url' => fn ($row) => route('admin.marketing.announcements.subscribers', [
                'product' => request()->route('product'), 'subscriber' => $row->id,
            ]),
        ]);
    }
}
