<?php

namespace Saccharine\Templates\Drivers\Concerns;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Saccharine\Templates\Contracts\DocumentedContextResolverInterface;
use Saccharine\Templates\Models\TemplateVersion;

trait ResolvesBinaryAssets
{
    /**
     * Execute a callback with a local readable file path for the version's
     * stored binary asset, transparently streaming remote disks to a temp file
     * and cleaning up afterwards.
     *
     * @template TReturn
     *
     * @param  callable(string): TReturn  $callback
     * @return TReturn
     */
    protected function withLocalAssetPath(TemplateVersion $version, string $extension, callable $callback): mixed
    {
        if (! $version->asset_path) {
            throw new RuntimeException(
                "Template version [{$version->id}] does not have an asset_path configured."
            );
        }

        $diskName = $version->meta['disk'] ?? config('filesystems.default');
        $disk = Storage::disk($diskName);

        if (! $disk->exists($version->asset_path)) {
            throw new RuntimeException(
                "Template asset [{$version->asset_path}] was not found on disk [{$diskName}]."
            );
        }

        $candidatePath = $disk->path($version->asset_path);

        if (is_string($candidatePath) && is_file($candidatePath)) {
            return $callback($candidatePath);
        }

        $stream = $disk->readStream($version->asset_path);

        if (! is_resource($stream)) {
            throw new RuntimeException(
                "Unable to read template asset [{$version->asset_path}] from disk [{$diskName}]."
            );
        }

        $tempPath = $this->createTempFile($extension);

        try {
            $output = fopen($tempPath, 'wb');

            if (! is_resource($output)) {
                throw new RuntimeException("Unable to open temporary file [{$tempPath}] for writing.");
            }

            try {
                stream_copy_to_stream($stream, $output);
            } finally {
                fclose($output);
            }

            return $callback($tempPath);
        } finally {
            fclose($stream);

            if (is_file($tempPath)) {
                @unlink($tempPath);
            }
        }
    }

    protected function createTempFile(string $extension): string
    {
        $base = tempnam(sys_get_temp_dir(), 'saccharine_tpl_');

        if ($base === false) {
            throw new RuntimeException('Unable to create temporary file for template hydration.');
        }

        $target = $base . '.' . ltrim($extension, '.');

        if (! @rename($base, $target)) {
            @unlink($base);

            throw new RuntimeException("Unable to prepare temporary file [{$target}].");
        }

        return $target;
    }

    /**
     * Validate discovered placeholder variables against a DocumentedContextResolverInterface
     * if one is configured on the version.
     *
     * @param  array<int, string>  $variables
     * @param  array<int, string>  $ignoredPrefixes
     * @return array<int, string>
     */
    protected function validateVariablesAgainstResolver(
        TemplateVersion $version,
        array $variables,
        array $ignoredPrefixes = [],
    ): array {
        $resolverClass = $version->resolver_class;

        if (! $resolverClass || ! class_exists($resolverClass)) {
            return [];
        }

        $resolver = app($resolverClass);

        if (! $resolver instanceof DocumentedContextResolverInterface) {
            return [];
        }

        $documented = array_keys($resolver->availableVariables());
        $ambientSlots = is_array($version->meta['ambient_slots'] ?? null)
            ? $version->meta['ambient_slots']
            : [];

        $errors = [];

        foreach (array_unique($variables) as $variable) {
            if (in_array($variable, $documented, true)) {
                continue;
            }

            if ($this->matchesAnyPrefix($variable, $ambientSlots)) {
                continue;
            }

            if ($this->matchesAnyPrefix($variable, $ignoredPrefixes)) {
                continue;
            }

            $errors[] = "Unknown template placeholder [\${{$variable}}] is not declared by [{$resolverClass}].";
        }

        return $errors;
    }

    /**
     * @param  array<int, string>  $prefixes
     */
    protected function matchesAnyPrefix(string $variable, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            $normalized = rtrim((string) $prefix, '.');

            if ($normalized !== '' && ($variable === $normalized || str_starts_with($variable, $normalized . '.'))) {
                return true;
            }
        }

        return false;
    }
}
