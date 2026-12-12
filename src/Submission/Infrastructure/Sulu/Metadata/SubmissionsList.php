<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Infrastructure\Sulu\Metadata;

use Yiggle\Hive\Form\Application\Admin\Metadata\AdminListBuilder;
use Yiggle\Hive\Form\Application\Admin\Metadata\AdminListInterface;
use Yiggle\Hive\Form\Application\Pricing\FormPaymentProfileInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;

/**
 * Leaves out the total and the "awaiting payment" status without Commerce.
 *
 * @internal
 */
final readonly class SubmissionsList implements AdminListInterface
{
    public function __construct(
        private FormPaymentProfileInterface $payments,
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
        $list->column('reference', 'yiggle_hive.submission.reference')->visible()->searchable()->notSortable();
        $list->column('createdAt', 'yiggle_hive.submission.date')->alwaysVisible()->notSortable()
            ->type('datetime')->shrink()->filter('date');
        $list->column('email', 'yiggle_hive.submission.email')->alwaysVisible()->searchable()->notSortable();
        if ($this->payments->offersPrices()) {
            $list->column('total', 'yiggle_hive.submission.total')->visible()->notSortable()->shrink();
        }

        $statuses = [];
        foreach (SubmissionStatus::cases() as $status) {
            if ($this->payments->offersPayments() || $status !== SubmissionStatus::AwaitingPayment) {
                $statuses[$status->value] = 'yiggle_hive.submission.filter.status.' . $status->value;
            }
        }
        $list->column('status', 'yiggle_hive.submission.status')->alwaysVisible()->notSortable()->shrink()
            ->filterOptions($statuses);
        if ($this->payments->offersPayments()) {
            $list->column('paymentStatus', 'yiggle_hive.submission.payment_status')->visible()->notSortable()
                ->type('hive_payment_status')->shrink();
        }
        $list->column('confirmation', 'yiggle_hive.submission.confirmation.title')->alwaysVisible()->notSortable();
        $list->column('handled', 'yiggle_hive.submission.handled')->alwaysVisible()->notSortable()
            ->type('bool')->shrink()->filter('boolean');
    }
}
