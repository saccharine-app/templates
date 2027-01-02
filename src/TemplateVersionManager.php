<?php

namespace Saccharine\Templates;

use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Saccharine\Templates\Contracts\ValidatableDriverInterface;
use Saccharine\Templates\Events\TemplateVersionArchived;
use Saccharine\Templates\Events\TemplateVersionPublished;
use Saccharine\Templates\Exceptions\ImmutableTemplateVersionException;
use Saccharine\Templates\Exceptions\TemplateValidationException;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\TemplateAuthorizer;
use Saccharine\Templates\Support\TemplateDriverRegistry;

class TemplateVersionManager
{
    public function __construct(
        protected ?TemplateDriverRegistry $driverRegistry = null,
        protected ?TemplateAuthorizer $authorizer = null,
    ) {
        $this->driverRegistry ??= app(TemplateDriverRegistry::class);
        $this->authorizer ??= app(TemplateAuthorizer::class);
    }

    /**
     * Run a callback with permission enforcement temporarily disabled
     * (useful for trusted headless queue workers or CLI jobs).
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function withoutAuthorization(callable $callback): mixed
    {
        return $this->authorizer->withoutAuthorization($callback);
    }

    /**
     * Create a new draft version with the next sequential version_number.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createDraft(
        Template $template,
        array $attributes = [],
        ?Authenticatable $actor = null,
    ): TemplateVersion {
        $driver = (string) ($attributes['driver'] ?? config('templates.default_driver', 'blade'));

        $this->authorizer->authorizeDriver($driver, $actor);

        $resolvedActor = $this->authorizer->resolveActor($actor);
        $meta = is_array($attributes['meta'] ?? null) ? $attributes['meta'] : [];

        if ($resolvedActor !== null && ! array_key_exists('authored_by', $meta)) {
            $meta['authored_by'] = $resolvedActor->getAuthIdentifier();
        }

        if ($meta !== [] || array_key_exists('meta', $attributes)) {
            $attributes['meta'] = $meta;
        }

        return DB::transaction(function () use ($template, $attributes, $driver): TemplateVersion {
            $nextNumber = ((int) $template->versions()->max('version_number')) + 1;

            return $template->versions()->create(array_merge([
                'driver' => $driver,
            ], $attributes, [
                'status' => 'draft',
                'version_number' => $nextNumber,
            ]));
        });
    }

    /**
     * Clone an existing version's payload into a new draft.
     */
    public function cloneAsDraft(
        TemplateVersion $source,
        ?Authenticatable $actor = null,
    ): TemplateVersion {
        $meta = is_array($source->meta) ? $source->meta : null;

        if ($meta !== null) {
            unset($meta['authored_by'], $meta['published_by']);
        }

        return $this->createDraft($source->template, [
            'driver' => $source->driver,
            'resolver_class' => $source->resolver_class,
            'content' => $source->content,
            'asset_path' => $source->asset_path,
            'meta' => $meta,
        ], $actor);
    }

    /**
     * Publish a draft version, automatically closing out any overlapping
     * active version at the cut-over timestamp.
     */
    public function publish(
        TemplateVersion $draft,
        ?DateTimeInterface $effectiveFrom = null,
        ?Authenticatable $actor = null,
    ): TemplateVersion {
        if (! $draft->isDraft()) {
            throw ImmutableTemplateVersionException::mustBeDraft($draft);
        }

        $this->authorizer->authorizePublish($draft, $actor);
        $this->validateDraft($draft);

        $effectiveAt = $effectiveFrom ? Carbon::instance($effectiveFrom) : now();
        $resolvedActor = $this->authorizer->resolveActor($actor);

        $published = DB::transaction(function () use ($draft, $effectiveAt, $resolvedActor): TemplateVersion {
            $overlapping = $draft->template->versions()
                ->where('id', '!=', $draft->id)
                ->where('status', 'published')
                ->where(function ($query) use ($effectiveAt) {
                    $query->whereNull('effective_from')
                        ->orWhere('effective_from', '<=', $effectiveAt);
                })
                ->where(function ($query) use ($effectiveAt) {
                    $query->whereNull('effective_until')
                        ->orWhere('effective_until', '>', $effectiveAt);
                })
                ->get();

            foreach ($overlapping as $active) {
                $active->update([
                    'effective_until' => $effectiveAt,
                ]);
            }

            $updates = [
                'status' => 'published',
                'effective_from' => $effectiveAt,
            ];

            if ($resolvedActor !== null) {
                $meta = is_array($draft->meta) ? $draft->meta : [];
                $meta['published_by'] = $resolvedActor->getAuthIdentifier();
                $updates['meta'] = $meta;
            }

            $draft->update($updates);

            return $draft->fresh();
        });

        TemplateVersionPublished::dispatch($published);

        return $published;
    }

    protected function validateDraft(TemplateVersion $draft): void
    {
        if (! $this->driverRegistry->has($draft->driver)) {
            return;
        }

        $driver = $this->driverRegistry->get($draft->driver);

        if (! $driver instanceof ValidatableDriverInterface) {
            return;
        }

        $errors = $driver->validate($draft);

        if ($errors !== []) {
            throw TemplateValidationException::forVersion($draft, $errors);
        }
    }

    /**
     * Archive a version so it is no longer eligible for active resolution.
     */
    public function archive(
        TemplateVersion $version,
        ?DateTimeInterface $effectiveUntil = null,
        ?Authenticatable $actor = null,
    ): TemplateVersion {
        $this->authorizer->authorizeArchive($version, $actor);

        $archived = DB::transaction(function () use ($version, $effectiveUntil): TemplateVersion {
            $version->update([
                'status' => 'archived',
                'effective_until' => $effectiveUntil ? Carbon::instance($effectiveUntil) : ($version->effective_until ?? now()),
            ]);

            return $version->fresh();
        });

        TemplateVersionArchived::dispatch($archived);

        return $archived;
    }

    /**
     * Roll back to a prior version.
     *
     * By default ($cloneForward = true), clones the target payload into a new
     * published version to preserve a strictly append-only audit timeline.
     * When $cloneForward = false, archives the current active version and
     * restores the target version in place.
     */
    public function rollback(
        TemplateVersion $target,
        bool $cloneForward = true,
        ?DateTimeInterface $effectiveFrom = null,
        ?Authenticatable $actor = null,
    ): TemplateVersion {
        $this->authorizer->authorizeRollback($target, $actor);

        if ($cloneForward) {
            return $this->authorizer->withoutAuthorization(function () use ($target, $effectiveFrom, $actor): TemplateVersion {
                $draft = $this->cloneAsDraft($target, $actor);

                return $this->publish($draft, $effectiveFrom, $actor);
            });
        }

        $effectiveAt = $effectiveFrom ? Carbon::instance($effectiveFrom) : now();

        [$restored, $archivedCurrent] = DB::transaction(function () use ($target, $effectiveAt): array {
            $target = $target->fresh();
            $current = $target->template->activeVersion($effectiveAt);
            $archived = null;

            if ($current && $current->id !== $target->id) {
                $current->update([
                    'status' => 'archived',
                    'effective_until' => $effectiveAt,
                ]);
                $archived = $current->fresh();
            }

            $target->update([
                'status' => 'published',
                'effective_until' => null,
            ]);

            return [$target->fresh(), $archived];
        });

        if ($archivedCurrent !== null) {
            TemplateVersionArchived::dispatch($archivedCurrent);
        }

        TemplateVersionPublished::dispatch($restored);

        return $restored;
    }
}
