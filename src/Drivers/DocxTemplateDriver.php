<?php

namespace Saccharine\Templates\Drivers;

use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;
use Saccharine\Templates\Contracts\AcceptsUploadedAssetsInterface;
use Saccharine\Templates\Contracts\TemplateDriverInterface;
use Saccharine\Templates\Contracts\ValidatableDriverInterface;
use Saccharine\Templates\Drivers\Concerns\ResolvesBinaryAssets;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\TemplateContext;
use Throwable;

class DocxTemplateDriver implements AcceptsUploadedAssetsInterface, TemplateDriverInterface, ValidatableDriverInterface
{
    use ResolvesBinaryAssets;

    public function __construct()
    {
        if (! class_exists(TemplateProcessor::class)) {
            throw new RuntimeException(
                'The DOCX template driver requires [phpoffice/phpword]. Install it with: composer require phpoffice/phpword'
            );
        }
    }

    public function key(): string
    {
        return 'docx';
    }

    public function label(): string
    {
        return 'Word Document (.docx)';
    }

    public function isTextBased(): bool
    {
        return false;
    }

    public function acceptedMimeTypes(): array
    {
        return [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ];
    }

    public function render(TemplateVersion $version, TemplateContext $context): string
    {
        $cloneRows = is_array($version->meta['clone_rows'] ?? null)
            ? $version->meta['clone_rows']
            : [];

        return $this->withLocalAssetPath(
            $version,
            'docx',
            fn (string $path): string => $this->hydratePath($path, $context, $cloneRows),
        );
    }

    public function renderRaw(string $source, TemplateContext $context): string
    {
        if (! is_file($source)) {
            throw new RuntimeException("DOCX template source file [{$source}] does not exist.");
        }

        return $this->hydratePath($source, $context);
    }

    /**
     * Validate that the DOCX asset exists, opens cleanly in TemplateProcessor,
     * and matches documented resolver variables when a DocumentedContextResolverInterface is bound.
     *
     * @return array<int, string>
     */
    public function validate(TemplateVersion $version): array
    {
        if (! $version->asset_path) {
            return ['A .docx asset file must be uploaded before publishing.'];
        }

        try {
            $variables = $this->withLocalAssetPath($version, 'docx', function (string $path): array {
                $processor = new TemplateProcessor($path);

                return $processor->getVariables();
            });
        } catch (Throwable $e) {
            return ['Invalid .docx template asset: ' . $e->getMessage()];
        }

        $cloneRowPrefixes = [];
        $cloneRows = $version->meta['clone_rows'] ?? [];

        if (is_array($cloneRows)) {
            foreach ($cloneRows as $slot => $anchor) {
                $cloneRowPrefixes[] = (string) $slot;
                $anchorPrefix = explode('.', (string) $anchor)[0] ?? '';

                if ($anchorPrefix !== '') {
                    $cloneRowPrefixes[] = $anchorPrefix;
                }
            }
        }

        return $this->validateVariablesAgainstResolver($version, $variables, $cloneRowPrefixes);
    }

    /**
     * @param  array<string, string>  $cloneRows
     */
    protected function hydratePath(string $sourcePath, TemplateContext $context, array $cloneRows = []): string
    {
        $processor = new TemplateProcessor($sourcePath);
        $nested = $context->toArray();

        foreach ($cloneRows as $slotKey => $anchorPlaceholder) {
            $rows = data_get($nested, $slotKey);

            if (! is_array($rows) || $rows === []) {
                continue;
            }

            $formattedRows = [];

            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $formatted = [];

                foreach ($row as $field => $value) {
                    $formatted[(string) $field] = $this->stringifyValue($value);
                }

                $formattedRows[] = $formatted;
            }

            if ($formattedRows !== []) {
                $processor->cloneRowAndSetValues((string) $anchorPlaceholder, $formattedRows);
            }
        }

        foreach ($context->toFlatArray() as $key => $value) {
            if (is_array($value)) {
                continue;
            }

            $processor->setValue((string) $key, $this->stringifyValue($value));
        }

        $outputPath = $this->createTempFile('docx');

        try {
            $processor->saveAs($outputPath);
            $bytes = file_get_contents($outputPath);

            if ($bytes === false) {
                throw new RuntimeException('Failed to read hydrated DOCX output.');
            }

            return $bytes;
        } finally {
            if (is_file($outputPath)) {
                @unlink($outputPath);
            }
        }
    }

    protected function stringifyValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}
