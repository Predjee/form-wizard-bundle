<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Fixtures\Extension\Upgraded;

use Symfony\Component\Form\Extension\Core\Type\TextType;
use Yiggle\Hive\Form\Domain\FieldType\AbstractWizardFieldTypeHandler;

/**
 * A host field type registered by hand with the service tag from before the rename to Yiggle Hive.
 */
final class UpgradedTaggedFieldTypeHandler extends AbstractWizardFieldTypeHandler
{
    public const string KEY = 'acme_upgraded_tagged';

    public const string OLD_TAG = 'yiggle_form_wizard.field_type_handler';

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
