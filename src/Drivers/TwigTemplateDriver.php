<?php

namespace Saccharine\Templates\Drivers;

use RuntimeException;
use Saccharine\Templates\Contracts\TemplateDriverInterface;
use Saccharine\Templates\Contracts\ValidatableDriverInterface;
use Saccharine\Templates\Models\TemplateVersion;
use Saccharine\Templates\Support\TemplateContext;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityError;
use Twig\Sandbox\SecurityPolicy;

class TwigTemplateDriver implements TemplateDriverInterface, ValidatableDriverInterface
{
    /**
     * @param  array<string, mixed>|null  $config
     */
    public function __construct(
        protected ?array $config = null,
    ) {
        if (! class_exists(Environment::class)) {
            throw new RuntimeException(
                'The Twig template driver requires [twig/twig]. Install it with: composer require twig/twig'
            );
        }
    }

    public function key(): string
    {
        return 'twig';
    }

    public function label(): string
    {
        return 'Twig (Sandboxed)';
    }

    public function isTextBased(): bool
    {
        return true;
    }

    public function render(TemplateVersion $version, TemplateContext $context): string
    {
        return $this->renderRaw((string) $version->content, $context);
    }

    public function renderRaw(string $source, TemplateContext $context): string
    {
        $twig = $this->makeEnvironment($source);

        return $twig->render('template', $context->toArray());
    }

    /**
     * Validate syntax and sandbox policy rules before saving or publishing,
     * returning line-numbered error messages when issues are detected.
     *
     * @return array<int, string>
     */
    public function validate(TemplateVersion $version): array
    {
        $source = (string) $version->content;

        try {
            $twig = $this->makeEnvironment($source);
            $wrapper = $twig->load('template');
            $template = $wrapper->unwrap();

            if (method_exists($template, 'ensureSecurityChecked')) {
                $template->ensureSecurityChecked();
            } elseif (method_exists($template, 'checkSecurity')) {
                $template->checkSecurity();
            }

            return [];
        } catch (SecurityError|TwigError $e) {
            return [$this->formatTwigError($e)];
        }
    }

    protected function makeEnvironment(string $source): Environment
    {
        $cfg = $this->resolvedConfig();

        $twig = new Environment(new ArrayLoader(['template' => $source]), [
            'strict_variables' => (bool) ($cfg['strict_variables'] ?? true),
            'autoescape' => $cfg['autoescape'] ?? 'html',
            'cache' => false,
        ]);

        $policy = new SecurityPolicy(
            allowedTags: $cfg['allowed_tags'] ?? ['if', 'for', 'set', 'verbatim'],
            allowedFilters: $cfg['allowed_filters'] ?? [
                'escape',
                'upper',
                'lower',
                'title',
                'capitalize',
                'trim',
                'nl2br',
                'date',
                'number_format',
                'round',
                'abs',
                'default',
                'first',
                'last',
                'length',
                'join',
                'slice',
                'replace',
                'split',
                'striptags',
                'url_encode',
            ],
            allowedMethods: $cfg['allowed_methods'] ?? [],
            allowedProperties: $cfg['allowed_properties'] ?? [],
            allowedFunctions: $cfg['allowed_functions'] ?? ['range', 'min', 'max', 'cycle'],
        );

        $twig->addExtension(new SandboxExtension($policy, true));

        return $twig;
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolvedConfig(): array
    {
        if ($this->config !== null) {
            return $this->config;
        }

        $configured = config('templates.twig', []);

        return is_array($configured) ? $configured : [];
    }

    protected function formatTwigError(TwigError $e): string
    {
        $line = $e->getTemplateLine();
        $message = $e->getRawMessage();

        if ($line > 0) {
            return "Line {$line}: {$message}";
        }

        return $message;
    }
}
