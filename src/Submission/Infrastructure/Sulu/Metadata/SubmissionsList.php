<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Submission\Infrastructure\Sulu\Metadata;

use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\FormWizardBundle\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\FormWizardBundle\Form\Application\Commerce\CommerceFeature;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;

/**
 * Leaves out the total and the "awaiting payment" status without Commerce (ADR 009).
 *
 * @internal
 */
final readonly class SubmissionsList implements AdminListInterface
{
    public function __construct(
        private CommerceFeature $commerce,
    ) {
    }

    #[\Override]
    public static function key(): string
    {
        return SubmissionAdminKeys::LIST_KEY;
    }

    #[\Override]
    public function build(AdminListBuilder $list): void
    {
        $commerce = $this->commerce->isEnabled();

        $list->column('id', 'yiggle_form_wizard.submission.reference')->visible()->searchable()->notSortable();
        $list->column('createdAt', 'yiggle_form_wizard.submission.date')->alwaysVisible()->notSortable()
            ->type('datetime')->shrink()->filter('date');
        $list->column('email', 'yiggle_form_wizard.submission.email')->alwaysVisible()->searchable()->notSortable();
        if ($commerce) {
            $list->column('total', 'yiggle_form_wizard.submission.total')->visible()->notSortable()->shrink();
        }

        $statuses = [];
        foreach (SubmissionStatus::cases() as $status) {
            if ($commerce || $status !== SubmissionStatus::AwaitingPayment) {
                $statuses[$status->value] = 'yiggle_form_wizard.submission.filter.status.' . $status->value;
            }
        }
        $list->column('status', 'yiggle_form_wizard.submission.status')->alwaysVisible()->notSortable()->shrink()
            ->filterOptions($statuses);
        if ($commerce) {
            $list->column('paymentStatus', 'yiggle_form_wizard.submission.payment_status')->visible()->notSortable()
                ->type('fw_payment_status')->shrink();
        }
        $list->column('confirmation', 'yiggle_form_wizard.submission.confirmation.title')->alwaysVisible()->notSortable();
        $list->column('handled', 'yiggle_form_wizard.submission.handled')->alwaysVisible()->notSortable()
            ->type('bool')->shrink()->filter('boolean');
    }
}
