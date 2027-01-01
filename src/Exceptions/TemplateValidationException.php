<?php

namespace Saccharine\Templates\Exceptions;

use RuntimeException;
use Saccharine\Templates\Models\TemplateVersion;

class TemplateValidationException extends RuntimeException
{
    /**
     * @param  array<int, string>  $errors
     */
    public function __construct(
        public readonly TemplateVersion $version,
        public readonly array $errors,
        string $message = '',
    ) {
        $summary = $message !== ''
            ? $message
            : sprintf(
                'Template version [%s] (v%d) failed validation: %s',
                $version->id,
                $version->version_number,
                implode('; ', $errors),
            );

        parent::__construct($summary);
    }

    /**
     * @param  array<int, string>  $errors
     */
    public static function forVersion(TemplateVersion $version, array $errors): self
    {
        return new self($version, $errors);
    }
}