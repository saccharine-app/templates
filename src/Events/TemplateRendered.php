<?php

namespace Saccharine\Templates\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Saccharine\Templates\Models\TemplateVersion;

class TemplateRendered
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  array<int, string>  $ambientSlots
     */
    public function __construct(
        public readonly string $driver,
        public readonly ?TemplateVersion $version,
        public readonly ?string $templateKey,
        public readonly float $durationMs,
        public readonly int $outputBytes,
        public readonly array $ambientSlots = [],
    ) {}
}
