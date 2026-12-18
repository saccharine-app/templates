<?php

namespace Saccharine\Templates\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TemplateCategory extends Model
{
    protected $guarded = [];

    public function templates(): HasMany
    {
        return $this->hasMany(Template::class);
    }
}