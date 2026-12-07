<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Fixtures\Extension\Upgraded;

use Symfony\Component\Form\Extension\Core\Type\TextType;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\AbstractWizardFieldTypeHandler;
use Yiggle\FormWizardBundle\Form\Domain\FieldType\AsWizardFieldType;

/**
 * A host field type written against the names from before the rename to Yiggle Hive.
 */
#[AsWizardFieldType(self::KEY)]
final class UpgradedNamedFieldTypeHandler extends AbstractWizardFieldTypeHandler
{
    public const string KEY = 'acme_upgraded_named';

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
