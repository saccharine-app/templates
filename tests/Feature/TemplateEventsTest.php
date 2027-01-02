<?php

use Illuminate\Support\Facades\Event;
use Saccharine\Templates\Events\TemplateRendered;
use Saccharine\Templates\Events\TemplateVersionArchived;
use Saccharine\Templates\Events\TemplateVersionPublished;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Support\AmbientContextRegistry;
use Saccharine\Templates\TemplateEngine;
use Saccharine\Templates\TemplateVersionManager;

it('dispatches TemplateVersionArchived when archiving or performing in-place rollback', function () {
    Event::fake([TemplateVersionArchived::class, TemplateVersionPublished::class]);

    $manager = app(TemplateVersionManager::class);
    $template = Template::create(['name' => 'Notice', 'key' => 'doc.notice']);

    $v1 = $manager->publish($manager->createDraft($template, ['content' => 'v1']), now()->subDays(2));
    $v2 = $manager->publish($manager->createDraft($template, ['content' => 'v2']), now()->subDay());

    $manager->rollback($v1, cloneForward: false);

    Event::assertDispatched(TemplateVersionArchived::class, fn (TemplateVersionArchived $e) => $e->version->id === $v2->id);

    $manager->archive($v1);

    Event::assertDispatched(TemplateVersionArchived::class, fn (TemplateVersionArchived $e) => $e->version->id === $v1->id);
    Event::assertDispatchedTimes(TemplateVersionArchived::class, 2);
});

it('dispatches TemplateRendered once per render across renderRaw, renderByKey, renderVersion, and renderMany', function () {
    Event::fake([TemplateRendered::class]);

    app(AmbientContextRegistry::class)->register('system', fn () => ['env' => 'test']);

    $manager = app(TemplateVersionManager::class);
    $engine = app(TemplateEngine::class);

    $t1 = Template::create(['name' => 'Email', 'key' => 'packet.email']);
    $v1 = $manager->publish($manager->createDraft($t1, [
        'driver' => 'blade',
        'content' => 'Hello {{ $name }} ({{ $system["env"] }})',
        'meta' => ['ambient_slots' => ['system']],
    ]));

    $t2 = Template::create(['name' => 'Summary', 'key' => 'packet.summary']);
    $manager->publish($manager->createDraft($t2, [
        'driver' => 'markdown',
        'content' => '# {{ $name }}',
    ]));

    $raw = $engine->renderRaw('Raw {{ $x }}', ['x' => 'ok']);
    $byKey = $engine->renderByKey('packet.email', input: ['name' => 'Ada']);
    $byVersion = $engine->renderVersion($v1, input: ['name' => 'Grace']);
    $batch = $engine->renderMany(['packet.email', 'packet.summary'], input: ['name' => 'Linus']);

    expect($raw)->toBe('Raw ok')
        ->and($byKey)->toBe('Hello Ada (test)')
        ->and($byVersion)->toBe('Hello Grace (test)')
        ->and($batch['packet.email'])->toBe('Hello Linus (test)');

    // 1 raw + 1 byKey + 1 byVersion + 2 batch = 5 total (no double-firing on renderByKey)
    Event::assertDispatchedTimes(TemplateRendered::class, 5);

    Event::assertDispatched(TemplateRendered::class, function (TemplateRendered $event) use ($byKey, $v1) {
        return $event->driver === 'blade'
            && $event->version?->id === $v1->id
            && $event->templateKey === 'packet.email'
            && $event->outputBytes === strlen($byKey)
            && $event->ambientSlots === ['system']
            && $event->durationMs >= 0;
    });

    Event::assertDispatched(TemplateRendered::class, function (TemplateRendered $event) use ($raw) {
        return $event->driver === 'blade'
            && $event->version === null
            && $event->templateKey === null
            && $event->outputBytes === strlen($raw);
    });
});

it('suppresses TemplateRendered when dispatch_rendered is disabled in config', function () {
    Event::fake([TemplateRendered::class]);
    config()->set('templates.events.dispatch_rendered', false);

    app(TemplateEngine::class)->renderRaw('Silent {{ $x }}', ['x' => 'mode']);

    Event::assertNotDispatched(TemplateRendered::class);
});
