<?php

declare(strict_types=1);

namespace Yiggle\Hive\Submission\Application\Receipt;

use Symfony\Component\Form\Flow\FormFlowInterface;
use Yiggle\Hive\Form\Application\Pricing\PriceCalculatorInterface;
use Yiggle\Hive\Form\Domain\Model\FormInterface;
use Yiggle\Hive\Form\Domain\Receipt\ReceiptInterface;
use Yiggle\Hive\Shared\Domain\Types;
use Yiggle\Hive\Submission\Application\Flow\SubmissionFlowData;

/**
 * @internal Resolves receipt models for completed submissions.
 *           This is an internal helper service.
 * @phpstan-import-type SubmittedData from Types
 */
final readonly class ReceiptResolver
{
    public function __construct(
        private PriceCalculatorInterface $priceCalculator,
    ) {
    }

    public function fromFlow(FormFlowInterface $flow, FormInterface $wizard): ReceiptInterface
    {
        $flowData = SubmissionFlowData::fromArray(
            is_array($flow->getData()) ? $flow->getData() : []
        );

        return $this->priceCalculator->getReceipt($wizard, $flowData->steps);
    }

    /**
     * @param array<string, mixed>|null $savedArray
     * @param array<string, mixed> $postData
     */
    public function fromSessionWithPost(
        FormInterface $wizard,
        ?array $savedArray,
        array $postData,
    ): ReceiptInterface {
        $flowData = SubmissionFlowData::fromArray(is_array($savedArray) ? $savedArray : []);
        $flowData = $flowData->withMergedPostData($postData);

        return $this->priceCalculator->getReceipt($wizard, $flowData->steps);
    }
}
