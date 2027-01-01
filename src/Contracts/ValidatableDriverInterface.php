<?php

namespace Saccharine\Templates\Contracts;

use Saccharine\Templates\Models\TemplateVersion;

interface ValidatableDriverInterface
{
    /**
     * Validate a TemplateVersion before saving or publishing.
     *
     * Return an empty array if valid, or a list of human-readable error
     * messages (e.g., syntax errors, disallowed tags, missing PDF fields).
     *
     * @return array<int, string>
     */
    public function validate(TemplateVersion $version): array;
}