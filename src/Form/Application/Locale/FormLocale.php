<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Application\Locale;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Translation\LocaleSwitcher;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface;

/**
 * Runs work for a form in the form's language (ADR 001), so mails, receipts and webhook labels rendered
 * outside the frontend request do not fall back to whatever locale the worker or admin happens to have.
 *
 * @internal
 */
final readonly class FormLocale
{
    public function __construct(
        private LocaleSwitcher $switcher,
        #[Autowire(param: 'kernel.default_locale')]
        private string $defaultLocale,
    ) {
    }

    public function of(WizardFormInterface $form): string
    {
        return $form->getLocale() ?? $this->defaultLocale;
    }

    /**
     * @template T
     *
     * @param callable(): T $callback
     * @return T
     */
    public function run(WizardFormInterface $form, callable $callback): mixed
    {
        return $this->switcher->runWithLocale($this->of($form), static fn (): mixed => $callback());
    }
}
