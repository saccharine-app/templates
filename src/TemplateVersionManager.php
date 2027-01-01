<?php

namespace Saccharine\Templates;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Saccharine\Templates\Events\TemplateVersionPublished;
use Saccharine\Templates\Exceptions\ImmutableTemplateVersionException;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Models\TemplateVersion;

class TemplateVersionManager
{
    /**
     * Create a new draft version with the next sequential version_number.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createDraft(Template $template, array $attributes = []): TemplateVersion
    {
        return DB::transaction(function () use ($template, $attributes): TemplateVersion {
            $nextNumber = ((int) $template->versions()->max('version_number')) + 1;

            return $template->versions()->create(array_merge([
                'driver' => config('templates.default_driver', 'blade'),
            ], $attributes, [
                'status' => 'draft',
                'version_number' => $nextNumber,
            ]));
        });
    }

    /**
     * Clone an existing version's payload into a new draft.
     */
    public function cloneAsDraft(TemplateVersion $source): TemplateVersion
    {
        return $this->createDraft($source->template, [
            'driver' => $source->driver,
            'resolver_class' => $source->resolver_class,
            'content' => $source->content,
            'asset_path' => $source->asset_path,
            'meta' => $source->meta,
        ]);
    }

    /**
     * Publish a draft version, automatically closing out any overlapping
     * active version at the cut-over timestamp.
     */
    public function publish(
        TemplateVersion $draft,
        ?DateTimeInterface $effectiveFrom = null,
    ): TemplateVersion {
        if (! $draft->isDraft()) {
            throw ImmutableTemplateVersionException::mustBeDraft($draft);
        }

        $effectiveAt = $effectiveFrom ? Carbon::instance($effectiveFrom) : now();

        $published = DB::transaction(function () use ($draft, $effectiveAt): TemplateVersion {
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

            $draft->update([
                'status' => 'published',
                'effective_from' => $effectiveAt,
            ]);

            return $draft->fresh();
        });

        TemplateVersionPublished::dispatch($published);

        return $published;
    }

    /**
     * Archive a version so it is no longer eligible for active resolution.
     */
    public function archive(
        TemplateVersion $version,
        ?DateTimeInterface $effectiveUntil = null,
    ): TemplateVersion {
        $version->update([
            'status' => 'archived',
            'effective_until' => $effectiveUntil ? Carbon::instance($effectiveUntil) : ($version->effective_until ?? now()),
        ]);

        return $version->fresh();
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
    ): TemplateVersion {
        if ($cloneForward) {
            $draft = $this->cloneAsDraft($target);

            return $this->publish($draft, $effectiveFrom);
        }

        $effectiveAt = $effectiveFrom ? Carbon::instance($effectiveFrom) : now();

        $restored = DB::transaction(function () use ($target, $effectiveAt): TemplateVersion {
            $target = $target->fresh();
            $current = $target->template->activeVersion($effectiveAt);

            if ($current && $current->id !== $target->id) {
                $this->archive($current, $effectiveAt);
            }

            $target->update([
                'status' => 'published',
                'effective_until' => null,
            ]);

            return $target->fresh();
        });

        TemplateVersionPublished::dispatch($restored);

        return $restored;
    }
}