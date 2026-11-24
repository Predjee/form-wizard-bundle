<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FieldMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\FormMetadataVisitorInterface;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\ItemMetadata;
use Sulu\Bundle\AdminBundle\Metadata\FormMetadata\SectionMetadata;
use Sulu\Bundle\AdminBundle\Metadata\ListMetadata\ListMetadata;
use Sulu\Bundle\AdminBundle\Metadata\ListMetadata\ListMetadataVisitorInterface;
use Yiggle\FormWizardBundle\Application\Service\CommerceFeature;
use Yiggle\FormWizardBundle\Infrastructure\Sulu\Admin\FormWizardKeys;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;

/**
 * Hides the payment, receipt and discount settings and the submission total when commerce is disabled.
 * Sulu offers no way to remove a nested item, so form items get a visible condition that is never met;
 * the stored values stay untouched for when commerce is enabled again.
 *
 * @internal
 */
final readonly class CommerceMetadataVisitor implements FormMetadataVisitorInterface, ListMetadataVisitorInterface
{
    /**
     * Commerce items per form key: section names and property names.
     */
    private const array FORM_ITEMS = [
        FormWizardKeys::FORM_DETAILS => [
            'showReceipt', 'discountCodesEnabled', 'paymentMode', 'paymentProvider', 'currency', 'fixedAmount',
            'paymentPendingTitle', 'paymentPendingText', 'paymentFailedTitle', 'paymentFailedText',
        ],
        FormWizardKeys::FORM_EMAIL => ['includeReceiptInAdminMail', 'includeReceiptInCustomerMail', 'payment_mails'],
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

    #[\Override]
    public function visitListMetadata(ListMetadata $listMetadata, string $key, string $locale, array $metadataOptions = []): void
    {
        if ($key !== FormWizardKeys::LIST_KEY_SUBMISSIONS || $this->commerce->isEnabled()) {
            return;
        }

        $fields = $listMetadata->getFields();
        if (isset($fields['total'])) {
            $listMetadata->removeField('total');
        }

        $status = $fields['status'] ?? null;
        $parameters = $status?->getFilterTypeParameters();
        if ($status !== null && \is_array($parameters['options'] ?? null)) {
            unset($parameters['options'][SubmissionStatus::AwaitingPayment->value]);
            $status->setFilterTypeParameters($parameters);
        }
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
