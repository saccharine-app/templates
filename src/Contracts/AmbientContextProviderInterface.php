<?php

namespace Saccharine\Templates\Contracts;

use Saccharine\Templates\Support\TemplateContext;

interface AmbientContextProviderInterface
{
    /**
     * The slot namespace this provider supplies (e.g., 'system', 'organization').
     */
    public function namespace(): string;

    /**
     * Resolve the ambient value for this slot only when needed.
     *
     * @param  array<string, mixed>  $input
     */
    public function resolve(array $input = []): mixed;
}