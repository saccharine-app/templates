<?php

namespace Saccharine\Templates\Drivers;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;
use Saccharine\Templates\Contracts\AcceptsUploadedAssetsInterface;
use Saccharine\Templates\Contracts\TemplateDriverInterface;
use Saccharine\Templates\Contracts\ValidatableDriverInterface;
use Saccharine\Templates\Drivers\Concerns\ResolvesBinaryAssets;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\TemplateContext;
use Throwable;

class XlsxTemplateDriver implements AcceptsUploadedAssetsInterface, TemplateDriverInterface, ValidatableDriverInterface
{
    use ResolvesBinaryAssets;

    protected const PLACEHOLDER_PATTERN = '/\$\{([A-Za-z0-9_.-]+)\}/';

    public function __construct()
    {
        if (! class_exists(IOFactory::class)) {
            throw new RuntimeException(
                'The XLSX template driver requires [phpoffice/phpspreadsheet]. Install it with: composer require phpoffice/phpspreadsheet'
            );
        }
    }

    public function key(): string
    {
        return 'xlsx';
    }

    public function label(): string
    {
        return 'Excel Spreadsheet (.xlsx)';
    }

    public function isTextBased(): bool
    {
        return false;
    }

    public function acceptedMimeTypes(): array
    {
        return [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];
    }

    public function render(TemplateVersion $version, TemplateContext $context): string
    {
        return $this->withLocalAssetPath(
            $version,
            'xlsx',
            fn (string $path): string => $this->hydratePath($path, $context),
        );
    }

    public function renderRaw(string $source, TemplateContext $context): string
    {
        if (! is_file($source)) {
            throw new RuntimeException("XLSX template source file [{$source}] does not exist.");
        }

        return $this->hydratePath($source, $context);
    }

    /**
     * Validate that the XLSX asset exists, is readable by PhpSpreadsheet,
     * and matches documented resolver variables when a DocumentedContextResolverInterface is bound.
     *
     * @return array<int, string>
     */
    public function validate(TemplateVersion $version): array
    {
        if (! $version->asset_path) {
            return ['An .xlsx asset file must be uploaded before publishing.'];
        }

        try {
            $variables = $this->withLocalAssetPath($version, 'xlsx', function (string $path): array {
                $reader = IOFactory::createReader('Xlsx');

                if (! $reader->canRead($path)) {
                    throw new RuntimeException('File is not a valid .xlsx workbook.');
                }

                $spreadsheet = $reader->load($path);

                try {
                    return $this->extractVariables($spreadsheet);
                } finally {
                    $spreadsheet->disconnectWorksheets();
                }
            });
        } catch (Throwable $e) {
            return ['Invalid .xlsx template asset: ' . $e->getMessage()];
        }

        return $this->validateVariablesAgainstResolver($version, $variables);
    }

    protected function hydratePath(string $sourcePath, TemplateContext $context): string
    {
        $spreadsheet = IOFactory::load($sourcePath);
        $flat = $context->toFlatArray();

        try {
            foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $cellIterator = $row->getCellIterator();
                    $cellIterator->setIterateOnlyExistingCells(true);

                    foreach ($cellIterator as $cell) {
                        $value = $cell->getValue();

                        if (! is_string($value) || str_starts_with($value, '=') || ! str_contains($value, '${')) {
                            continue;
                        }

                        // Preserve numeric cell types when the entire cell is a single numeric placeholder
                        if (preg_match('/^\$\{([A-Za-z0-9_.-]+)\}$/', trim($value), $exact)) {
                            $key = $exact[1];

                            if (array_key_exists($key, $flat) && (is_int($flat[$key]) || is_float($flat[$key]))) {
                                $cell->setValue($flat[$key]);

                                continue;
                            }
                        }

                        $replaced = preg_replace_callback(
                            self::PLACEHOLDER_PATTERN,
                            function (array $matches) use ($flat): string {
                                $key = $matches[1];

                                if (! array_key_exists($key, $flat)) {
                                    return $matches[0];
                                }

                                $val = $flat[$key];

                                if ($val === null) {
                                    return '';
                                }

                                if (is_bool($val)) {
                                    return $val ? 'true' : 'false';
                                }

                                return is_scalar($val) ? (string) $val : $matches[0];
                            },
                            $value,
                        );

                        if ($replaced !== null && $replaced !== $value) {
                            $cell->setValue($replaced);
                        }
                    }
                }
            }

            $outputPath = $this->createTempFile('xlsx');

            try {
                $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
                $writer->save($outputPath);

                $bytes = file_get_contents($outputPath);

                if ($bytes === false) {
                    throw new RuntimeException('Failed to read hydrated XLSX output.');
                }

                return $bytes;
            } finally {
                if (is_file($outputPath)) {
                    @unlink($outputPath);
                }
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * @return array<int, string>
     */
    protected function extractVariables(Spreadsheet $spreadsheet): array
    {
        $found = [];

        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cellIterator = $row->getCellIterator();
                $cellIterator->setIterateOnlyExistingCells(true);

                foreach ($cellIterator as $cell) {
                    $value = $cell->getValue();

                    if (! is_string($value) || str_starts_with($value, '=') || ! str_contains($value, '${')) {
                        continue;
                    }

                    if (preg_match_all(self::PLACEHOLDER_PATTERN, $value, $matches)) {
                        foreach ($matches[1] as $var) {
                            $found[] = $var;
                        }
                    }
                }
            }
        }

        return array_values(array_unique($found));
    }
}
