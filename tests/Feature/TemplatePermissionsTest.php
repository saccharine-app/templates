<?php

use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Saccharine\Templates\Drivers\TwigTemplateDriver;
use Saccharine\Templates\Exceptions\UnauthorizedTemplateActionException;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Policies\TemplateVersionPolicy;
use Saccharine\Templates\Support\TemplateDriverRegistry;
use Saccharine\Templates\TemplateEngine;
use Saccharine\Templates\TemplateVersionManager;

function makeTestUser(int $id, string $role): User
{
    $user = new class extends User {
        protected $guarded = [];
    };
    $user->id = $id;
    $user->role = $role;

    return $user;
}

it('restricts code-executing drivers to authorized developers when enforcement is enabled', function () {
    config()->set('templates.permissions.enforce', true);

    app(TemplateDriverRegistry::class)->register('twig', TwigTemplateDriver::class);

    Gate::define('templates.manage-code', fn ($user) => $user->role === 'developer');

    $manager = makeTestUser(1, 'manager');
    $developer = makeTestUser(2, 'developer');

    $versionManager = app(TemplateVersionManager::class);
    $template = Template::create(['name' => 'Contract', 'key' => 'doc.contract']);

    // Non-developer cannot create a Blade or Markdown draft
    expect(fn () => $versionManager->createDraft($template, [
        'driver' => 'blade',
        'content' => '{{ $name }}',
    ], actor: $manager))->toThrow(UnauthorizedTemplateActionException::class);

    expect(fn () => $versionManager->createDraft($template, [
        'driver' => 'markdown',
        'content' => '# {{ $name }}',
    ], actor: $manager))->toThrow(UnauthorizedTemplateActionException::class);

    // Non-developer CAN create a sandboxed Twig draft
    $twigDraft = $versionManager->createDraft($template, [
        'driver' => 'twig',
        'content' => 'Hello {{ name }}',
    ], actor: $manager);

    expect($twigDraft->driver)->toBe('twig')
        ->and($twigDraft->meta['authored_by'])->toBe(1);

    // Developer CAN create a Blade draft
    $bladeDraft = $versionManager->createDraft($template, [
        'driver' => 'blade',
        'content' => 'Hello {{ $name }}',
    ], actor: $developer);

    expect($bladeDraft->driver)->toBe('blade')
        ->and($bladeDraft->meta['authored_by'])->toBe(2);
});

it('enforces dual approval and lifecycle abilities when configured', function () {
    config()->set('templates.permissions.enforce', true);
    config()->set('templates.permissions.require_dual_approval', true);

    app(TemplateDriverRegistry::class)->register('twig', TwigTemplateDriver::class);

    Gate::define('templates.publish', fn ($user) => in_array($user->role, ['manager', 'approver'], true));
    Gate::define('templates.archive', fn ($user) => $user->role === 'approver');
    Gate::define('templates.rollback', fn ($user) => $user->role === 'approver');
    Gate::define('templates.render-historical', fn ($user) => $user->role === 'auditor');

    $author = makeTestUser(10, 'manager');
    $approver = makeTestUser(20, 'approver');
    $auditor = makeTestUser(30, 'auditor');

    $versionManager = app(TemplateVersionManager::class);
    $engine = app(TemplateEngine::class);
    $template = Template::create(['name' => 'Policy', 'key' => 'doc.policy']);

    $draft = $versionManager->createDraft($template, [
        'driver' => 'twig',
        'content' => 'Policy v1 for {{ client }}',
    ], actor: $author);

    // Author cannot self-publish under dual approval
    expect(fn () => $versionManager->publish($draft, actor: $author))
        ->toThrow(UnauthorizedTemplateActionException::class, 'secondary approval');

    // A distinct approver CAN publish
    $v1 = $versionManager->publish($draft, now()->subDay(), actor: $approver);

    expect($v1->isPublished())->toBeTrue()
        ->and($v1->meta['authored_by'])->toBe(10)
        ->and($v1->meta['published_by'])->toBe(20);

    // Non-auditor blocked from historical asOf lookup
    expect(fn () => $engine->renderByKey('doc.policy', input: ['client' => 'Acme'], asOf: now()->subHours(2), actor: $author))
        ->toThrow(UnauthorizedTemplateActionException::class);

    // Auditor allowed to run historical asOf lookup
    $historical = $engine->renderByKey('doc.policy', input: ['client' => 'Acme'], asOf: now()->subHours(2), actor: $auditor);
    expect($historical)->toBe('Policy v1 for Acme');

    // Non-approver blocked from archiving; approver succeeds
    expect(fn () => $versionManager->archive($v1, actor: $author))
        ->toThrow(UnauthorizedTemplateActionException::class);

    $archived = $versionManager->archive($v1, actor: $approver);
    expect($archived->isArchived())->toBeTrue();

    // Approver can roll back even with dual approval enabled
    $rolledBack = $versionManager->rollback($v1, cloneForward: true, actor: $approver);
    expect($rolledBack->isPublished())->toBeTrue()
        ->and($rolledBack->version_number)->toBe(2);
});

it('supports withoutAuthorization bypass for headless workers and evaluates TemplateVersionPolicy', function () {
    config()->set('templates.permissions.enforce', true);
    config()->set('templates.permissions.require_dual_approval', true);

    Gate::define('templates.manage-code', fn ($user) => $user->role === 'developer');
    Gate::define('templates.publish', fn ($user) => in_array($user->role, ['developer', 'approver'], true));

    $manager = app(TemplateVersionManager::class);
    $template = Template::create(['name' => 'Worker Notice', 'key' => 'sys.worker']);

    // Trusted headless job bypasses user gates explicitly
    $published = $manager->withoutAuthorization(function () use ($manager, $template) {
        $draft = $manager->createDraft($template, ['driver' => 'blade', 'content' => 'OK']);

        return $manager->publish($draft);
    });

    expect($published->isPublished())->toBeTrue();

    // Policy checks
    $policy = new TemplateVersionPolicy();
    $dev = makeTestUser(1, 'developer');
    $approver = makeTestUser(2, 'approver');
    $editor = makeTestUser(3, 'editor');

    $draft = $manager->createDraft($template, ['driver' => 'blade', 'content' => 'Draft'], actor: $dev);

    expect($policy->create($dev, 'blade'))->toBeTrue()
        ->and($policy->create($editor, 'blade'))->toBeFalse()
        ->and($policy->create($editor, 'twig'))->toBeTrue()
        ->and($policy->update($dev, $draft))->toBeTrue()
        ->and($policy->update($editor, $draft))->toBeFalse()
        ->and($policy->update($dev, $published))->toBeFalse()
        ->and($policy->publish($dev, $draft))->toBeFalse() // same author under dual approval
        ->and($policy->publish($approver, $draft))->toBeTrue();
});
