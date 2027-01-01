<?php

use Illuminate\Support\Facades\Event;
use Saccharine\Templates\Events\TemplateVersionPublished;
use Saccharine\Templates\Exceptions\ImmutableTemplateVersionException;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\TemplateVersionManager;

it('allows editing and deleting draft versions', function () {
    $manager = app(TemplateVersionManager::class);
    $template = Template::create(['name' => 'Contract', 'key' => 'doc.contract']);

    $draft = $manager->createDraft($template, ['content' => 'v1 draft']);
    $draft->update(['content' => 'v1 draft edited']);

    expect($draft->fresh()->content)->toBe('v1 draft edited')
        ->and($draft->version_number)->toBe(1);

    $draft->delete();

    expect($template->versions()->count())->toBe(0);
});

it('prevents modifying payload or deleting published versions', function () {
    $manager = app(TemplateVersionManager::class);
    $template = Template::create(['name' => 'Contract', 'key' => 'doc.contract']);

    $v1 = $manager->publish($manager->createDraft($template, ['content' => 'v1 live']));

    expect(fn () => $v1->update(['content' => 'tampered']))
        ->toThrow(ImmutableTemplateVersionException::class);

    expect(fn () => $v1->delete())
        ->toThrow(ImmutableTemplateVersionException::class);
});

it('closes out the previous active version and dispatches an event when publishing', function () {
    Event::fake([TemplateVersionPublished::class]);

    $manager = app(TemplateVersionManager::class);
    $template = Template::create(['name' => 'Contract', 'key' => 'doc.contract']);

    $t1 = now()->subDay()->startOfSecond();
    $t2 = now()->startOfSecond();

    $v1 = $manager->publish($manager->createDraft($template, ['content' => 'v1']), $t1);
    $v2 = $manager->publish($manager->createDraft($template, ['content' => 'v2']), $t2);

    expect($v1->fresh()->effective_until->equalTo($t2))->toBeTrue()
        ->and($template->activeVersion($t1)->id)->toBe($v1->id)
        ->and($template->activeVersion($t2)->id)->toBe($v2->id);

    Event::assertDispatchedTimes(TemplateVersionPublished::class, 2);
});

it('clones the target version forward as a new published version on default rollback', function () {
    $manager = app(TemplateVersionManager::class);
    $template = Template::create(['name' => 'Contract', 'key' => 'doc.contract']);

    $v1 = $manager->publish($manager->createDraft($template, ['content' => 'good v1']), now()->subDays(2));
    $v2 = $manager->publish($manager->createDraft($template, ['content' => 'broken v2']), now()->subDay());

    $v3 = $manager->rollback($v1);

    expect($v3->version_number)->toBe(3)
        ->and($v3->status)->toBe('published')
        ->and($v3->content)->toBe('good v1')
        ->and($template->activeVersion()->id)->toBe($v3->id)
        ->and($v2->fresh()->effective_until)->not->toBeNull();
});

it('supports in-place rollback when cloneForward is false', function () {
    $manager = app(TemplateVersionManager::class);
    $template = Template::create(['name' => 'Contract', 'key' => 'doc.contract']);

    $v1 = $manager->publish($manager->createDraft($template, ['content' => 'good v1']), now()->subDays(2));
    $v2 = $manager->publish($manager->createDraft($template, ['content' => 'broken v2']), now()->subDay());

    $restored = $manager->rollback($v1, cloneForward: false);

    expect($restored->id)->toBe($v1->id)
        ->and($v2->fresh()->status)->toBe('archived')
        ->and($template->activeVersion()->id)->toBe($v1->id);
});