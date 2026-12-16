<?php

declare(strict_types=1);

namespace Yiggle\Hive\Ordering\Application\Admin\Inbox;

use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Ordering\Application\OfflinePayment\UnpaidOfflineOrdersInterface;
use Yiggle\Hive\Ordering\Domain\Repository\OrderRepositoryInterface;
use Yiggle\Hive\Payment\Domain\Model\PaymentMode;
use Yiggle\Hive\Payment\Domain\Repository\FormPaymentSettingsRepositoryInterface;
use Yiggle\Hive\Submission\Application\Admin\Inbox\InboxFilterInterface;
use Yiggle\Hive\Submission\Application\Admin\SubmissionListFilter;

/**
 * Orders of a form paid in cash or by transfer whose money has not come in, as an editor marks it.
 *
 * @internal
 */
#[AsTaggedItem(priority: 45)]
final readonly class NotYetPaidInboxFilter implements InboxFilterInterface
{
    public function __construct(
        private UnpaidOfflineOrdersInterface $unpaid,
        private FormPaymentSettingsRepositoryInterface $paymentSettings,
        private OrderRepositoryInterface $orders,
    ) {
    }

    #[\Override]
    public function key(): string
    {
        return 'not_paid';
    }

    #[\Override]
    public function label(): string
    {
        return 'yiggle_hive.submission.inbox.chip.not_paid';
    }

    #[\Override]
    public function isOfferedFor(FormInterface $form): bool
    {
        return $this->paymentSettings->settingsFor($form)->getPaymentMode() === PaymentMode::Offline
            && $this->orders->countByForm($form->getUuid()) > 0;
    }

    #[\Override]
    public function filter(string $formUuid): SubmissionListFilter
    {
        return new SubmissionListFilter(uuids: $this->unpaid->unpaidSubmissionsOf($formUuid));
    }
}
