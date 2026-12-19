<?php

namespace Saccharine\Templates\Exceptions;

use InvalidArgumentException;
use Saccharine\Templates\Contracts\ContextResolverInterface;

class InvalidContextResolverException extends InvalidArgumentException
{
    public static function forClass(string $resolverClass): self
    {
        return new self(
            "Resolver [{$resolverClass}] must implement " . ContextResolverInterface::class
        );
    }
}