<?php

use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpWord\PhpWord;
use Saccharine\Templates\Contracts\DocumentedContextResolverInterface;
use Saccharine\Templates\Drivers\DocxTemplateDriver;
use Saccharine\Templates\Drivers\XlsxTemplateDriver;
use Saccharine\Templates\Exceptions\TemplateValidationException;
use Saccharine\Templates\Models\Template;
use Saccharine\Templates\Support\TemplateContext;
use Saccharine\Templates\Support\TemplateDriverRegistry;
use Saccharine\Templates\TemplateEngine;
use Saccharine\Templates\TemplateVersionManager;

class OfficeDocumentedResolver implements DocumentedContextResolverInterface
{
    public function resolve(array $input): TemplateContext
    {
        return (new TemplateContext())
            ->add('client', ['name' => $input['client_name'] ?? 'Acme Corp'])
            ->add('order', [
                'reference' => 'ORD-2027',
                'subtotal' => 100.5,
                'tax' => 13.0,
            ])
            ->add('items', [
                ['item.name' => 'Widget', 'item.price' => '$10.00'],
                ['item.name' => 'Gadget', 'item.price' => '$25.00'],
            ]);
    }

    public function availableVariables(): array
    {
        return [
            'client.name' => 'Client legal name',
            'order.reference' => 'Order reference number',
            'order.subtotal' => 'Order subtotal',
            'order.tax' => 'Order tax',
        ];
    }

    public function sampleInput(): array
    {
        return ['client_name' => 'Acme Corp'];
    }
}

function createFixtureDocx(string $path, bool $includeUnknownVar = false): void
{
    $word = new PhpWord();
    $section = $word->addSection();
    $section->addText('Agreement for ${client.name} (${order.reference})');

    if ($includeUnknownVar) {
        $section->addText('Oops: ${unknown.field}');
    }

    $table = $section->addTable();
    $table->addRow();
    $table->addCell(3000)->addText('${item.name}');
    $table->addCell(2000)->addText('${item.price}');

    $word->save($path, 'Word2007');
}

function createFixtureXlsx(string $path, bool $includeUnknownVar = false): void
{
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setCellValue('A1', 'Invoice for ${client.name} (${order.reference})');
    $sheet->setCellValue('A2', 'Subtotal');
    $sheet->setCellValue('B2', '${order.subtotal}');
    $sheet->setCellValue('A3', 'Tax');
    $sheet->setCellValue('B3', '${order.tax}');
    $sheet->setCellValue('A4', 'Total');
    $sheet->setCellValue('B4', '=SUM(B2:B3)');

    if ($includeUnknownVar) {
        $sheet->setCellValue('A5', '${unknown.cell}');
    }

    IOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);
    $spreadsheet->disconnectWorksheets();
}

beforeEach(function () {
    Storage::fake('local');
    config()->set('filesystems.default', 'local');

    app(TemplateDriverRegistry::class)
        ->register('docx', DocxTemplateDriver::class)
        ->register('xlsx', XlsxTemplateDriver::class);
});

it('hydrates .docx templates with scalar values and cloned table rows', function () {
    $fixturePath = Storage::disk('local')->path('templates/contract.docx');
    @mkdir(dirname($fixturePath), 0777, true);
    createFixtureDocx($fixturePath);

    $manager = app(TemplateVersionManager::class);
    $engine = app(TemplateEngine::class);

    $template = Template::create(['name' => 'Word Contract', 'key' => 'doc.word']);
    $draft = $manager->createDraft($template, [
        'driver' => 'docx',
        'resolver_class' => OfficeDocumentedResolver::class,
        'asset_path' => 'templates/contract.docx',
        'meta' => [
            'disk' => 'local',
            'clone_rows' => ['items' => 'item.name'],
        ],
    ]);

    $published = $manager->publish($draft);
    expect($published->isPublished())->toBeTrue();

    $docxBytes = $engine->renderByKey('doc.word', input: ['client_name' => 'Wayne Enterprises']);

    $tmpOut = tempnam(sys_get_temp_dir(), 'out_docx_') . '.docx';
    file_put_contents($tmpOut, $docxBytes);

    try {
        $zip = new ZipArchive();
        expect($zip->open($tmpOut))->toBeTrue();
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        expect($xml)
            ->toContain('Agreement for Wayne Enterprises (ORD-2027)')
            ->toContain('Widget')
            ->toContain('$10.00')
            ->toContain('Gadget')
            ->toContain('$25.00');
    } finally {
        @unlink($tmpOut);
    }
});

it('validates .docx templates against missing assets and undocumented resolver placeholders', function () {
    $manager = app(TemplateVersionManager::class);
    $template = Template::create(['name' => 'Broken Word', 'key' => 'doc.word_bad']);

    // Missing asset_path
    $missingDraft = $manager->createDraft($template, ['driver' => 'docx']);
    expect(fn () => $manager->publish($missingDraft))
        ->toThrow(TemplateValidationException::class, 'asset file must be uploaded');

    // Unknown variable against DocumentedContextResolverInterface
    $badVarPath = Storage::disk('local')->path('templates/bad_var.docx');
    @mkdir(dirname($badVarPath), 0777, true);
    createFixtureDocx($badVarPath, includeUnknownVar: true);

    $badVarDraft = $manager->createDraft($template, [
        'driver' => 'docx',
        'resolver_class' => OfficeDocumentedResolver::class,
        'asset_path' => 'templates/bad_var.docx',
        'meta' => ['disk' => 'local', 'clone_rows' => ['items' => 'item.name']],
    ]);

    expect(fn () => $manager->publish($badVarDraft))
        ->toThrow(TemplateValidationException::class, 'unknown.field');
});

it('hydrates .xlsx templates preserving numeric cell types and Excel formulas', function () {
    $fixturePath = Storage::disk('local')->path('templates/invoice.xlsx');
    @mkdir(dirname($fixturePath), 0777, true);
    createFixtureXlsx($fixturePath);

    $manager = app(TemplateVersionManager::class);
    $engine = app(TemplateEngine::class);

    $template = Template::create(['name' => 'Excel Invoice', 'key' => 'doc.excel']);
    $draft = $manager->createDraft($template, [
        'driver' => 'xlsx',
        'resolver_class' => OfficeDocumentedResolver::class,
        'asset_path' => 'templates/invoice.xlsx',
        'meta' => ['disk' => 'local'],
    ]);

    $published = $manager->publish($draft);
    expect($published->isPublished())->toBeTrue();

    $xlsxBytes = $engine->renderByKey('doc.excel', input: ['client_name' => 'Stark Industries']);

    $tmpOut = tempnam(sys_get_temp_dir(), 'out_xlsx_') . '.xlsx';
    file_put_contents($tmpOut, $xlsxBytes);

    try {
        $loaded = IOFactory::load($tmpOut);
        $sheet = $loaded->getActiveSheet();

        expect($sheet->getCell('A1')->getValue())->toBe('Invoice for Stark Industries (ORD-2027)')
            ->and($sheet->getCell('B2')->getValue())->toBe(100.5)
            ->and($sheet->getCell('B3')->getValue())->toEqual(13.0)
            ->and($sheet->getCell('B4')->getValue())->toBe('=SUM(B2:B3)')
            ->and($sheet->getCell('B4')->getCalculatedValue())->toEqual(113.5);

        $loaded->disconnectWorksheets();
    } finally {
        @unlink($tmpOut);
    }
});

it('validates .xlsx templates against corrupt files and undocumented resolver placeholders', function () {
    $manager = app(TemplateVersionManager::class);
    $template = Template::create(['name' => 'Broken Excel', 'key' => 'doc.excel_bad']);

    // Corrupt non-xlsx file
    Storage::disk('local')->put('templates/corrupt.xlsx', 'definitely-not-a-zip');

    $corruptDraft = $manager->createDraft($template, [
        'driver' => 'xlsx',
        'asset_path' => 'templates/corrupt.xlsx',
        'meta' => ['disk' => 'local'],
    ]);

    expect(fn () => $manager->publish($corruptDraft))
        ->toThrow(TemplateValidationException::class, 'Invalid .xlsx template asset');

    // Unknown variable against DocumentedContextResolverInterface
    $badVarPath = Storage::disk('local')->path('templates/bad_var.xlsx');
    @mkdir(dirname($badVarPath), 0777, true);
    createFixtureXlsx($badVarPath, includeUnknownVar: true);

    $badVarDraft = $manager->createDraft($template, [
        'driver' => 'xlsx',
        'resolver_class' => OfficeDocumentedResolver::class,
        'asset_path' => 'templates/bad_var.xlsx',
        'meta' => ['disk' => 'local'],
    ]);

    expect(fn () => $manager->publish($badVarDraft))
        ->toThrow(TemplateValidationException::class, 'unknown.cell');
});
