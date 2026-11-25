<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadataVisitorInterface;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\ItemMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;

/**
 * Hides the payment, receipt and discount settings of a form when commerce is disabled. Sulu offers no way to remove
 * a nested item, so they get a visible condition that is never met; the stored values stay untouched for when
 * commerce is enabled again.
 *
 * @internal
 */
final readonly class CommerceFormMetadataVisitor implements FormMetadataVisitorInterface
{
    /**
     * Commerce items per form key: section names and property names.
     */
    private const array FORM_ITEMS = [
        FormAdminKeys::FORM_DETAILS => [
            'showReceipt', 'discountCodesEnabled', 'paymentMode', 'paymentProvider', 'currency', 'fixedAmount',
            'paymentPendingTitle', 'paymentPendingText', 'paymentFailedTitle', 'paymentFailedText',
        ],
        FormAdminKeys::FORM_EMAIL => ['includeReceiptInAdminMail', 'includeReceiptInCustomerMail', 'payment_mails'],
    ];

    private const string NEVER = 'false';

    public function __construct(
        private CommerceFeature $commerce,
    ) {
    }

    #[\Override]
    public function visitFormMetadata(FormMetadata $formMetadata, string $locale, array $metadataOptions = []): void
    {
        $names = self::FORM_ITEMS[$formMetadata->getKey()] ?? null;
        if ($names === null || $this->commerce->isEnabled()) {
            return;
        }

        $this->hide($formMetadata->getItems(), $names);
    }

    /**
     * @param array<ItemMetadata> $items
     * @param list<string> $names
     */
    private function hide(array $items, array $names): void
    {
        foreach ($items as $item) {
            if (\in_array($item->getName(), $names, true)) {
                $item->setVisibleCondition(self::NEVER);
                if ($item instanceof FieldMetadata) {
                    $item->setRequired(false);
                }

                continue;
            }
            if ($item instanceof SectionMetadata) {
                $this->hide($item->getItems(), $names);
            }
        }
    }
}
