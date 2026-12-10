<?php

declare(strict_types=1);

namespace Yiggle\Hive\Shared\Infrastructure\Compat;

use Twig\Environment;
use Twig\Node\Nodes;
use Twig\TwigFunction;

/**
 * Resolves the Twig function names from before the rename (`FormWizardNames::OLD_TWIG_FUNCTIONS`) to the current
 * function until 1.0, as an undefined-function callback, so the bundle's extensions only know the new names.
 *
 * @internal
 */
final class OldTwigFunctionNames
{
    /**
     * @var array<string, TwigFunction>
     */
    private array $resolved = [];

    /**
     * @param \Closure(): Environment $twig lazy, as the callback is registered on the environment itself
     */
    public function __construct(
        private readonly \Closure $twig,
    ) {
    }

    public function __invoke(string $name): TwigFunction|false
    {
        $newName = FormWizardNames::OLD_TWIG_FUNCTIONS[$name] ?? null;
        if ($newName === null) {
            return false;
        }

        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }

        $function = ($this->twig)()->getFunction($newName);
        if ($function === null) {
            return false;
        }

        trigger_deprecation('yiggle/hive-bundle', '0.6', 'The "%s" Twig function is deprecated, use "%s" instead; it will be removed in 1.0.', $name, $newName);

        return $this->resolved[$name] = new TwigFunction($name, $function->getCallable(), [
            'needs_environment' => $function->needsEnvironment(),
            'needs_context' => $function->needsContext(),
            'needs_charset' => $function->needsCharset(),
            'is_variadic' => $function->isVariadic(),
            'is_safe' => $function->getSafe(new Nodes()),
            'node_class' => $function->getNodeClass(),
        ]);
    }
}
