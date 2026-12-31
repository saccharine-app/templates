<?php

namespace Saccharine\Templates\Exceptions;

use RuntimeException;
use Saccharine\Templates\Models\TemplateVersion;

class ImmutableTemplateVersionException extends RuntimeException
{
    public static function cannotModifyPublished(TemplateVersion $version): self
    {
        return new self(
            "Template version [{$version->id}] (v{$version->version_number}) is [{$version->getOriginal('status')}] and its payload cannot be modified. Clone it to a new draft instead."
        );
    }

    public static function cannotDeletePublished(TemplateVersion $version): self
    {
        return new self(
            "Template version [{$version->id}] (v{$version->version_number}) is [{$version->getOriginal('status')}] and cannot be deleted. Archive it instead."
        );
    }

    public static function mustBeDraft(TemplateVersion $version): self
    {
        return new self(
            "Template version [{$version->id}] (v{$version->version_number}) must be in [draft] status to be published; currently [{$version->status}]."
        );
    }
}