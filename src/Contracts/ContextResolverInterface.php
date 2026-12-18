<?php

namespace Saccharine\Templates\Contracts;

use Saccharine\Templates\Support\TemplateContext;

interface ContextResolverInterface
{
    /**
     * Resolve starting pointers or workflow payloads (e.g., BPMN $userData)
     * into a predictable TemplateContext.
     *
     * @param  array<string, mixed>  $input
     */
    public function resolve(array $input): TemplateContext;
}