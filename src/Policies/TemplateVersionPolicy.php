<?php

namespace Saccharine\Templates\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\TemplateAuthorizer;

class TemplateVersionPolicy
{
    public function __construct(
        protected ?TemplateAuthorizer $authorizer = null,
    ) {
        $this->authorizer ??= app(TemplateAuthorizer::class);
    }

    public function create(Authenticatable $user, ?string $driver = null): bool
    {
        if ($driver !== null && $this->authorizer->isCodeDriver($driver)) {
            return $this->manageCodeDriver($user);
        }

        return true;
    }

    public function update(Authenticatable $user, TemplateVersion $version): bool
    {
        if (! $version->isDraft()) {
            return false;
        }

        if ($this->authorizer->isCodeDriver($version->driver)) {
            return $this->manageCodeDriver($user);
        }

        return true;
    }

    public function delete(Authenticatable $user, TemplateVersion $version): bool
    {
        if (! $version->isDraft()) {
            return false;
        }

        if ($this->authorizer->isCodeDriver($version->driver)) {
            return $this->manageCodeDriver($user);
        }

        return true;
    }

    public function publish(Authenticatable $user, TemplateVersion $version): bool
    {
        if (! $version->isDraft()) {
            return false;
        }

        $ability = $this->authorizer->ability('publish', 'templates.publish');

        if (! Gate::forUser($user)->allows($ability, $version)) {
            return false;
        }

        if (config('templates.permissions.require_dual_approval', false)) {
            $authoredBy = $version->meta['authored_by'] ?? null;

            if ($authoredBy !== null && (string) $user->getAuthIdentifier() === (string) $authoredBy) {
                return false;
            }
        }

        return true;
    }

    public function archive(Authenticatable $user, TemplateVersion $version): bool
    {
        $ability = $this->authorizer->ability('archive', 'templates.archive');

        return Gate::forUser($user)->allows($ability, $version);
    }

    public function rollback(Authenticatable $user, TemplateVersion $version): bool
    {
        $ability = $this->authorizer->ability('rollback', 'templates.rollback');

        return Gate::forUser($user)->allows($ability, $version);
    }

    public function manageCodeDriver(Authenticatable $user): bool
    {
        return $this->authorizer->canManageCodeDriver($user);
    }
}
