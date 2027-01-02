<?php

namespace Saccharine\Templates\Support;

use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Saccharine\Templates\Exceptions\UnauthorizedTemplateActionException;
use Saccharine\Templates\Models\TemplateVersion;

class TemplateAuthorizer
{
    protected bool $bypassed = false;

    public function isEnforced(): bool
    {
        return ! $this->bypassed && (bool) config('templates.permissions.enforce', false);
    }

    public function isCodeDriver(string $driver): bool
    {
        $codeDrivers = config('templates.permissions.code_drivers', ['blade', 'markdown']);

        return is_array($codeDrivers) && in_array($driver, $codeDrivers, true);
    }

    public function ability(string $key, string $default): string
    {
        return (string) config("templates.permissions.abilities.{$key}", $default);
    }

    public function resolveActor(?Authenticatable $actor = null): ?Authenticatable
    {
        return $actor ?? Auth::user();
    }

    public function canManageCodeDriver(?Authenticatable $actor = null): bool
    {
        $resolved = $this->resolveActor($actor);

        return $this->allows($resolved, $this->ability('manage_code_templates', 'templates.manage-code'));
    }

    public function authorizeDriver(string $driver, ?Authenticatable $actor = null): void
    {
        if (! $this->isEnforced() || ! $this->isCodeDriver($driver)) {
            return;
        }

        if (! $this->canManageCodeDriver($actor)) {
            throw UnauthorizedTemplateActionException::codeDriverForbidden($driver);
        }
    }

    public function authorizePublish(TemplateVersion $draft, ?Authenticatable $actor = null): void
    {
        if (! $this->isEnforced()) {
            return;
        }

        $resolved = $this->resolveActor($actor);
        $ability = $this->ability('publish', 'templates.publish');

        if (! $this->allows($resolved, $ability, $draft)) {
            throw UnauthorizedTemplateActionException::actionForbidden($ability);
        }

        if (config('templates.permissions.require_dual_approval', false)) {
            $authoredBy = $draft->meta['authored_by'] ?? null;

            if (
                $authoredBy !== null
                && $resolved !== null
                && (string) $resolved->getAuthIdentifier() === (string) $authoredBy
            ) {
                throw UnauthorizedTemplateActionException::dualApprovalRequired($draft);
            }
        }
    }

    public function authorizeArchive(TemplateVersion $version, ?Authenticatable $actor = null): void
    {
        if (! $this->isEnforced()) {
            return;
        }

        $ability = $this->ability('archive', 'templates.archive');

        if (! $this->allows($this->resolveActor($actor), $ability, $version)) {
            throw UnauthorizedTemplateActionException::actionForbidden($ability);
        }
    }

    public function authorizeRollback(TemplateVersion $target, ?Authenticatable $actor = null): void
    {
        if (! $this->isEnforced()) {
            return;
        }

        $ability = $this->ability('rollback', 'templates.rollback');

        if (! $this->allows($this->resolveActor($actor), $ability, $target)) {
            throw UnauthorizedTemplateActionException::actionForbidden($ability);
        }
    }

    public function authorizeHistoricalRender(?DateTimeInterface $asOf, ?Authenticatable $actor = null): void
    {
        if (! $this->isEnforced() || $asOf === null) {
            return;
        }

        $ability = $this->ability('render_historical', 'templates.render-historical');

        if (! $this->allows($this->resolveActor($actor), $ability)) {
            throw UnauthorizedTemplateActionException::actionForbidden($ability);
        }
    }

    /**
     * Temporarily bypass authorization checks for trusted headless jobs or CLI tasks.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function withoutAuthorization(callable $callback): mixed
    {
        $previous = $this->bypassed;
        $this->bypassed = true;

        try {
            return $callback();
        } finally {
            $this->bypassed = $previous;
        }
    }

    protected function allows(?Authenticatable $actor, string $ability, mixed $arguments = []): bool
    {
        if ($actor === null) {
            return Gate::forUser(null)->allows($ability, $arguments);
        }

        return Gate::forUser($actor)->allows($ability, $arguments);
    }
}
