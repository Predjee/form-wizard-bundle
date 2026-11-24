<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadataVisitorInterface;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\ItemMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata\ConditionFieldMetadataFactory;

/**
 * Adds the rule builder to receivers and customer text blocks on the email tab.
 *
 * @internal
 */
final readonly class MailConditionMetadataVisitor implements FormMetadataVisitorInterface
{
    private const array SCOPES = [
        'receivers' => 'receiver',
        'customerTextBlocks' => 'text_block',
    ];

    public function __construct(
        private ConditionFieldMetadataFactory $conditionFields,
    ) {
    }

    #[\Override]
    public function visitFormMetadata(FormMetadata $formMetadata, string $locale, array $metadataOptions = []): void
    {
        if ($formMetadata->getKey() !== 'fw_form_email') {
            return;
        }

        $this->visitItems($formMetadata->getItems(), $locale);
    }

    /**
     * @param array<ItemMetadata> $items
     */
    private function visitItems(array $items, string $locale): void
    {
        foreach ($items as $item) {
            if ($item instanceof SectionMetadata) {
                $this->visitItems($item->getItems(), $locale);
                continue;
            }

            $scope = $item instanceof FieldMetadata ? (self::SCOPES[$item->getName()] ?? null) : null;
            if ($scope === null) {
                continue;
            }

            foreach ($item->getTypes() as $type) {
                if (! \array_key_exists('conditions', $type->getItems())) {
                    $type->addItem($this->conditionFields->createConditionField($scope, $locale));
                }
            }
        }
    }
}
