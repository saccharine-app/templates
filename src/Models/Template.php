<?php

namespace Saccharine\Templates\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Template extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'tags' => 'array',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(TemplateCategory::class, 'template_category_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(TemplateVersion::class);
    }

    /**
     * Resolve the currently published version effective at the given moment.
     */
    public function activeVersion(?DateTimeInterface $at = null): ?TemplateVersion
    {
        $moment = $at ?? now();

        return $this->versions()
            ->where('status', 'published')
            ->where(function ($query) use ($moment) {
                $query->whereNull('effective_from')
                    ->orWhere('effective_from', '<=', $moment);
            })
            ->where(function ($query) use ($moment) {
                $query->whereNull('effective_until')
                    ->orWhere('effective_until', '>', $moment);
            })
            ->latest('version_number')
            ->first();
    }
}