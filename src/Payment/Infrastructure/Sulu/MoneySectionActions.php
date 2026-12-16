<?php

declare(strict_types=1);

namespace Yiggle\Hive\Payment\Infrastructure\Sulu;

use Sulu\Component\Security\Authorization\PermissionTypes;
use Symfony\Contracts\Translation\TranslatorInterface;
use Yiggle\Hive\Form\Application\Admin\FormAccessInterface;
use Yiggle\Hive\Ordering\Application\OfflinePayment\OfflinePayments;
use Yiggle\Hive\Ordering\Application\Refund\OrderRefunds;
use Yiggle\Hive\Ordering\Domain\Model\OrderInterface;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Submission\Application\Admin\SectionAction;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;

/**
 * The actions under the money section, each only for an editor it would work for: *Refund money…* for an order its
 * provider can refund, and *Mark as paid…* or its undo for an order paid outside the site.
 *
 * @internal
 */
final readonly class MoneySectionActions
{
    private const string DOMAIN = 'admin';

    public function __construct(
        private TranslatorInterface $translator,
        private ?OrderRefunds $orderRefunds = null,
        private ?FormAccessInterface $formAccess = null,
        private ?OfflinePayments $offlinePayments = null,
    ) {
    }

    /**
     * @return list<SectionAction>
     */
    public function of(OrderInterface $order, string $locale): array
    {
        $parameters = [
            'uuid' => $order->getSubmission()->getUuid(),
        ];
        $actions = [];
        if ($this->mayRefund($order)) {
            $actions[] = new SectionAction(
                'refund',
                $this->trans('refund_action', $locale),
                PaymentSubmissionDetailContributor::REFUND_ROUTE,
                $parameters,
                dialog: PaymentSubmissionDetailContributor::REFUND_DIALOG,
            );
        }
        if (! $this->mayChangeSubmissions($order)) {
            return $actions;
        }
        if ($this->offlinePayments?->canReceive($order) === true) {
            $actions[] = new SectionAction(
                'receive_payment',
                $this->trans('receive_payment_action', $locale),
                PaymentSubmissionDetailContributor::OFFLINE_PAYMENT_ROUTE,
                $parameters,
                dialog: PaymentSubmissionDetailContributor::OFFLINE_PAYMENT_DIALOG,
            );
        }
        if ($this->offlinePayments?->canUndo($order) === true) {
            $actions[] = new SectionAction(
                'undo_payment',
                $this->trans('undo_payment_action', $locale),
                PaymentSubmissionDetailContributor::OFFLINE_PAYMENT_UNDO_ROUTE,
                $parameters,
            );
        }

        return $actions;
    }

    /**
     * The same checks as the refund endpoints, so the action is only offered to an editor it would work for.
     */
    private function mayRefund(OrderInterface $order): bool
    {
        $formUuid = $order->getSubmission()->getForm()->getUuid();

        return $this->formAccess !== null
            && $this->orderRefunds?->canRefund($order) === true
            && $this->formAccess->isGranted($formUuid, SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            && $this->formAccess->isGranted($formUuid, PaymentAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            && $this->formAccess->isGranted($formUuid, PaymentAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);
    }

    /**
     * The same checks as the offline payment endpoints.
     */
    private function mayChangeSubmissions(OrderInterface $order): bool
    {
        $formUuid = $order->getSubmission()->getForm()->getUuid();

        return $this->formAccess !== null
            && $this->formAccess->isGranted($formUuid, SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::VIEW)
            && $this->formAccess->isGranted($formUuid, SubmissionAdminKeys::SECURITY_CONTEXT, PermissionTypes::EDIT);
    }

    private function trans(string $key, string $locale): string
    {
        return $this->translator->trans('yiggle_hive.submission.inbox.detail.' . $key, [], self::DOMAIN, $locale);
    }
}
