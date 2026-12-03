<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Check;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;
use Yiggle\FormWizardBundle\Shared\Application\Check\CheckResult;
use Yiggle\FormWizardBundle\Shared\Application\Check\SetupCheckInterface;

/**
 * The page template set in yiggle_form_wizard.preview.template exists.
 *
 * @internal
 */
final readonly class PreviewTemplateCheck implements SetupCheckInterface
{
    private const string LABEL = 'Preview template';

    public function __construct(
        private Environment $twig,
        #[Autowire(param: 'yiggle_form_wizard.preview.template')]
        private ?string $template,
    ) {
    }

    #[\Override]
    public function check(): array
    {
        if ($this->template === null || $this->template === '') {
            return [CheckResult::ok(self::LABEL, 'The preview uses the default page template of the form\'s webspace.')];
        }

        if (! $this->twig->getLoader()->exists($this->template)) {
            return [CheckResult::error(self::LABEL, \sprintf(
                'Template "%s" does not exist. Fix yiggle_form_wizard.preview.template or create the template.',
                $this->template,
            ))];
        }

        return [CheckResult::ok(self::LABEL, \sprintf('The preview renders in "%s".', $this->template))];
    }
}
