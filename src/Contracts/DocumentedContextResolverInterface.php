<?php

namespace Saccharine\Templates\Contracts;

interface DocumentedContextResolverInterface extends ContextResolverInterface
{
    /**
     * Describe the dot-notation variables this resolver provides
     * (useful for Filament cheat sheets, autocomplete, and linting).
     *
     * Example:
     * [
     *     'order.reference' => 'Unique order reference number',
     *     'client.name' => 'Full legal name of the client',
     * ]
     *
     * @return array<string, string>
     */
    public function availableVariables(): array;

    /**
     * Return sample input pointers suitable for running a dry-run preview
     * in admin UIs or automated tests.
     *
     * @return array<string, mixed>
     */
    public function sampleInput(): array;
}