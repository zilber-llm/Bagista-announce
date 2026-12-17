<?php

use Norea\Announce\Models\Subscriber;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Product\Models\ProductAttributeValue;

require __DIR__.'/bootstrap.php';

$old = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
$subscriber = Subscriber::findOrFail($old['subscriber_id']);
$attribute = app(AttributeRepository::class)->find($old['attribute_id']);

foreach (['email', 'name', 'locale'] as $field) {
    if ($subscriber->{$field} !== $old['subscriber'][$field]) {
        throw new RuntimeException('Lost legacy '.$field);
    }
}

if ($subscriber->notified_at->toDateTimeString() !== '2026-01-01 12:00:00' || $subscriber->confirmed_at !== null) {
    throw new RuntimeException('Historical sent date or consent changed.');
}

if ((string) $attribute->default_value !== '0' || ! $attribute->is_user_defined) {
    throw new RuntimeException('Attribute metadata repair failed.');
}

$values = ProductAttributeValue::where('attribute_id', $attribute->id)->orderBy('id')->get()->toArray();

if ($values !== $old['value']) {
    throw new RuntimeException('Product attribute values changed.');
}

echo 'PASS: attribute ID, product values, subscriber identity/name/locale/sent date retained; legacy consent remains unconfirmed.'.PHP_EOL;
