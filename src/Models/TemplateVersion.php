<?php

namespace Saccharine\Templates\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TemplateVersion extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected $casts = [
        'effective_from' => 'datetime',
        'effective_until' => 'datetime',
        'meta' => 'array',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(Template::class);
    }
}