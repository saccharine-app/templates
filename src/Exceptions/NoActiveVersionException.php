<?php

namespace Saccharine\Templates\Exceptions;

use DateTimeInterface;
use RuntimeException;

class NoActiveVersionException extends RuntimeException
{
    public static function forTemplate(string $key, ?DateTimeInterface $asOf = null): self
    {
        $when = $asOf ? $asOf->format(DateTimeInterface::ATOM) : 'now';

        return new self("No active published version found for template [{$key}] as of [{$when}].");
    }

    public static function forVersionId(string $key, string $versionId): self
    {
        return new self("Template version [{$versionId}] was not found for template [{$key}].");
    }
}