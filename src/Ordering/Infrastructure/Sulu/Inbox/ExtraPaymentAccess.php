<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Infrastructure\Sulu\Inbox;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Domain\Model\SubmissionInterface;

/**
 * The same rights as a refund.
 *
 * @internal
 */
final readonly class ExtraPaymentAccess
{
    public function __construct(
        private FormAccessInterface $formAccess,
    ) {
    }

    public function maySendBack(SubmissionInterface $submission): bool
    {
        $formUuid = $submission->getForm()->getUuid();

        return $this->formAccess->isGranted($formUuid, SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            && $this->formAccess->isGranted($formUuid, PaymentAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            && $this->formAccess->isGranted($formUuid, PaymentAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);
    }
}
