<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Application\Service;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Yiggle\FormWizardBundle\Application\Contract\EventBusInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionCreatorInterface;
use Yiggle\FormWizardBundle\Application\Contract\WizardSubmissionRepositoryInterface;
use Yiggle\FormWizardBundle\Application\Data\WizardFlowData;
use Yiggle\FormWizardBundle\Application\Event\WizardSubmissionCreatedEvent;
use Yiggle\FormWizardBundle\Application\Security\ReturnUrlServiceInterface;
use Yiggle\FormWizardBundle\Application\Upload\UploadFinalizer;
use Yiggle\FormWizardBundle\Domain\Contract\ConditionEvaluatorInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Factory\WizardSubmissionFactoryInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardFormInterface;
use Yiggle\FormWizardBundle\Domain\Contract\Model\WizardSubmissionInterface;
use Yiggle\FormWizardBundle\Domain\Payment\PaymentMode;
use Yiggle\FormWizardBundle\Domain\Submission\SubmissionStatus;

/**
 * @internal This service orchestrates creation of wizard submissions and is considered
 *           an internal implementation detail of the bundle.
 */
final readonly class WizardSubmissionCreator implements WizardSubmissionCreatorInterface
{
    public function __construct(
        private RequestStack $requestStack,
        private ReturnUrlServiceInterface $returnUrlService,
        private PriceCalculatorInterface $priceCalculator,
        private WizardSubmissionRepositoryInterface $submissions,
        private WizardSubmissionFactoryInterface $factory,
        private EventBusInterface $eventBus,
        private ConditionEvaluatorInterface $conditionEvaluator,
        private ?UploadFinalizer $uploads = null,
        private DiscountResolver $discounts = new DiscountResolver(),
        private ?CapacityService $capacity = null,
    ) {
    }

    /**
     * @return array{submission: WizardSubmissionInterface, noPaymentRequired: bool}
     */
    public function create(WizardFormInterface $wizard, WizardFlowData $data, string $currency): array
    {
        $submittedData = $this->discounts->snapshot($wizard, $this->conditionEvaluator->visibleFields($wizard, $data->steps)->filter($data->steps));
        $request = $this->requestStack->getCurrentRequest();
        $receipt = $this->priceCalculator->getReceipt($wizard, $submittedData);

        $submission = $this->factory->createNew();

        $submission->setForm($wizard);
        $submission->setData($this->uploads?->finalize($wizard, $submittedData, $submission->getUuid()) ?? $submittedData);
        $submission->setTotalAmountCents($receipt->getTotalCents());
        $submission->setCurrency($currency);

        if ($request instanceof Request) {
            $returnTo = $this->resolveReturnTo($request, $wizard->getUuid());
            if ($returnTo) {
                $submission->setReturnUrl($returnTo);
            }
        }

        $noPaymentRequired = $wizard->getPaymentSettings()->getPaymentMode() === PaymentMode::None || $receipt->getTotalCents() <= 0;
        // A paid submission holds its place from the start; the payment attempt itself is created by the initiator.
        $submission->setStatus($noPaymentRequired ? SubmissionStatus::Completed : SubmissionStatus::AwaitingPayment);

        $save = fn () => $this->submissions->save($submission);
        if ($this->capacity !== null) {
            $this->capacity->guard($wizard, $submittedData, $save);
        } else {
            $save();
        }
        $this->eventBus->dispatch(new WizardSubmissionCreatedEvent($wizard, $submission, $submittedData));

        return [
            'submission' => $submission,
            'noPaymentRequired' => $noPaymentRequired,
        ];
    }

    private function resolveReturnTo(Request $request, string $wizardUuid): ?string
    {
        try {
            $fromSession = $request->getSession()->get('fw_return_to_' . $wizardUuid);
            if (\is_string($fromSession)) {
                $fromSession = $this->returnUrlService->normalize($fromSession);
                if (
                    $fromSession !== null
                    && (str_starts_with($fromSession, '/') || $this->returnUrlService->isSameHostAbsoluteUrl($fromSession, $request))
                ) {
                    return $fromSession;
                }
            }
        } catch (\Throwable) {
        }

        return $this->returnUrlService->resolveReturnTo($request);
    }
}
