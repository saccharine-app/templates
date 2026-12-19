<?php

use Saccharine\Templates\Support\TemplateContext;

it('stores namespaced slots and flattens them with dot notation', function () {
    $context = (new TemplateContext())
        ->add('order', ['reference' => 'ORD-1042', 'total' => 250.00])
        ->add('client', ['name' => 'Acme Corp']);

    expect($context->toArray())->toBe([
        'order' => ['reference' => 'ORD-1042', 'total' => 250.00],
        'client' => ['name' => 'Acme Corp'],
    ]);

    expect($context->toFlatArray())->toBe([
        'order.reference' => 'ORD-1042',
        'order.total' => 250.00,
        'client.name' => 'Acme Corp',
    ]);
});

it('merges contexts immutably without mutating the base context', function () {
    $base = (new TemplateContext())
        ->add('client', ['name' => 'Acme Corp']);

    $extended = $base->merge(['extra' => ['fee' => 15.00]]);

    expect($base->has('extra'))->toBeFalse()
        ->and($extended->has('client'))->toBeTrue()
        ->and($extended->get('extra'))->toBe(['fee' => 15.00]);
});