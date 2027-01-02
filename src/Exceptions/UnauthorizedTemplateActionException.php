<?php

namespace Saccharine\Templates\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Saccharine\Templates\Models\TemplateVersion;

class UnauthorizedTemplateActionException extends AuthorizationException
{
    public static function codeDriverForbidden(string $driver): self
    {
        return new self(
            "You are not authorized to author or manage templates using code-executing driver [{$driver}]."
        );
    }

    public static function actionForbidden(string $ability): self
    {
        return new self(
            "You are not authorized to perform template action [{$ability}]."
        );
    }

    public static function dualApprovalRequired(TemplateVersion $version): self
    {
        return new self(
            "Template version [{$version->id}] (v{$version->version_number}) requires secondary approval from a different user before publishing."
        );
    }
}
