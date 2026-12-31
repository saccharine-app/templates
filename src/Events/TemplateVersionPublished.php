<?php

namespace Saccharine\Templates\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Saccharine\Templates\Models\TemplateVersion;

class TemplateVersionPublished
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly TemplateVersion $version,
    ) {}
}