<?php

namespace Saccharine\Templates\Exceptions;

use RuntimeException;

class TemplateNotFoundException extends RuntimeException
{
    public static function forKey(string $key): self
    {
        return new self("Template with key [{$key}] was not found or is inactive.");
    }
}