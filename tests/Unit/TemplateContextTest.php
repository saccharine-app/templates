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