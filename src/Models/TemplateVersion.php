<?php

namespace Saccharine\Templates\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Saccharine\Templates\Exceptions\ImmutableTemplateVersionException;

class TemplateVersion extends Model
{
    use HasUuids;

    /** @var array<int, string> */
    protected const IMMUTABLE_FIELDS = [
        'driver',
        'resolver_class',
        'content',
        'asset_path',
        'meta',
        'version_number',
    ];

    protected $guarded = [];

    protected $casts = [
        'effective_from' => 'datetime',
        'effective_until' => 'datetime',
        'meta' => 'array',
    ];

    protected static function booted(): void
    {
        static::updating(function (TemplateVersion $version): void {
            if ($version->getOriginal('status') === 'draft') {
                return;
            }

            if ($version->isDirty(self::IMMUTABLE_FIELDS)) {
                throw ImmutableTemplateVersionException::cannotModifyPublished($version);
            }
        });

        static::deleting(function (TemplateVersion $version): void {
            if ($version->getOriginal('status') !== 'draft') {
                throw ImmutableTemplateVersionException::cannotDeletePublished($version);
            }
        });
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }
}