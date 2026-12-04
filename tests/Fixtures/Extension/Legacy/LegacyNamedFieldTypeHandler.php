<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Fixtures\Extension\Legacy;

use Symfony\Component\Form\Extension\Core\Type\TextType;
use Yiggle\FormWizardBundle\Form\Application\FieldType\AsWizardFieldType;
use Yiggle\FormWizardBundle\Submission\UserInterface\FieldType\AbstractWizardFieldTypeHandler;

/**
 * A host field type written against the 0.5 names, which stay working until 2.0.
 */
#[AsWizardFieldType(self::KEY)]
final class LegacyNamedFieldTypeHandler extends AbstractWizardFieldTypeHandler
{
    public const string KEY = 'acme_legacy_named';

    #[\Override]
    public function getSymfonyType(): string
    {
        return TextType::class;
    }

    #[\Override]
    public function getSuluProperties(): array
    {
        return [];
    }

    #[\Override]
    public function buildSymfonyOptions(array $config): array
    {
        return [];
    }
}
