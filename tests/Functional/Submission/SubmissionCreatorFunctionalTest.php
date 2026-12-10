<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Submission;

use Yiggle\Hive\Form\Domain\Model\Form;
use Yiggle\Hive\Submission\Application\Flow\SubmissionCreator;
use Yiggle\Hive\Submission\Application\Flow\SubmissionFlowData;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Submission\Domain\Model\SubmissionStatus;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Payment\PaymentLookup;

final class SubmissionCreatorFunctionalTest extends FunctionalTestCase
{
    use PaymentLookup;

    public function testItCreatesAndPersistsSubmission(): void
    {
        $wizard = new Form('wizard-1');
        $wizard->setTitle('Test');

        $this->em->persist($wizard);
        $this->em->flush();

        $data = new SubmissionFlowData();
        $data->steps = [
            'step-1' => [
                'email' => 'customer@example.com',
            ],
        ];

        /** @var SubmissionCreator $creator */
        $creator = static::getContainer()->get(SubmissionCreator::class);

        $result = $creator->create($wizard, $data, 'EUR');

        self::assertArrayHasKey('submission', $result);
        self::assertArrayHasKey('held', $result);

        $uuid = $result['submission']->getUuid();

        $this->em->clear();
        $saved = $this->em->find(Submission::class, $uuid);

        self::assertNotNull($saved);
        self::assertSame('EUR', $saved->getCurrency());
        // A free form completes straight away, without any payment attempt.
        self::assertSame(SubmissionStatus::Completed, $saved->getStatus());
        self::assertNotNull($saved->getCompletedAt());
        self::assertSame([], $this->payments()->paymentsOf($saved));
    }

    public function testItStoresTheGivenReturnUrl(): void
    {
        $wizard = new Form('wizard-return');
        $wizard->setTitle('Test');
        $this->em->persist($wizard);
        $this->em->flush();

        /** @var SubmissionCreator $creator */
        $creator = static::getContainer()->get(SubmissionCreator::class);
        $result = $creator->create($wizard, new SubmissionFlowData(), 'EUR', 'https://example.com/pagina');

        self::assertSame('https://example.com/pagina', $result['submission']->getReturnUrl());
    }
}
