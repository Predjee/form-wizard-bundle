<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Metadata;

use Sulu\Bundle\AdminBundle\Metadata\ListMetadata\ListMetadata;
use Sulu\Bundle\AdminBundle\Metadata\ListMetadata\ListMetadataVisitorInterface;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;

/**
 * Removes the total column and the "awaiting payment" status filter from the submission list when commerce is
 * disabled.
 *
 * @internal
 */
final readonly class CommerceSubmissionListMetadataVisitor implements ListMetadataVisitorInterface
{
    public function __construct(
        private CommerceFeature $commerce,
    ) {
    }

    #[\Override]
    public function visitListMetadata(ListMetadata $listMetadata, string $key, string $locale, array $metadataOptions = []): void
    {
        if ($key !== SubmissionAdminKeys::LIST_KEY || $this->commerce->isEnabled()) {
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
}
