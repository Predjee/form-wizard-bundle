<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Shared;

use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCodeSeries;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountType;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Activity\DiscountCodeRemovedActivityEvent;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Activity\DiscountCodeSeriesRemovedActivityEvent;
use Yiggle\FormWizardBundle\Processing\Application\Admin\ProcessingAdminKeys;
use Yiggle\FormWizardBundle\Processing\Application\Queue\MessageQueueInterface;
use Yiggle\FormWizardBundle\Processing\Infrastructure\Sulu\Activity\FailedMessageRemovedActivityEvent;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Shared\RecordingDomainEventCollector;

/**
 * Every admin delete writes an activity entry (FW-969). Forms and submissions are covered by their own trash and
 * admin write tests.
 */
final class AdminDeleteActivityFunctionalTest extends FunctionalTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->client->disableReboot();
    }

    public function testDeletingADiscountCodeIsLogged(): void
    {
        $code = new DiscountCode()->setCode('SUMMER')->setType(DiscountType::Fixed)->setValue(500);
        $this->em->persist($code);
        $this->em->flush();

        $this->client->request('DELETE', '/admin/api/fw/discount-codes/' . $code->getUuid());

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $activity = $this->onlyActivity();
        self::assertInstanceOf(DiscountCodeRemovedActivityEvent::class, $activity);
        self::assertSame('removed', $activity->getEventType());
        self::assertSame(CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_CODES, $activity->getResourceKey());
        self::assertSame($code->getUuid(), $activity->getResourceId());
        self::assertSame('SUMMER', $activity->getResourceTitle());
        self::assertSame(CommerceAdminKeys::SECURITY_CONTEXT, $activity->getResourceSecurityContext());
    }

    public function testDeletingADiscountCodeSeriesIsLoggedOnce(): void
    {
        $series = new DiscountCodeSeries()->setName('Members')->setType(DiscountType::Fixed)->setValue(500);
        $this->em->persist($series);
        $this->em->persist($series->newCode('MEMBER-1'));
        $this->em->persist($series->newCode('MEMBER-2'));
        $this->em->flush();

        $this->client->request('DELETE', '/admin/api/fw/discount-code-series/' . $series->getUuid());

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $activity = $this->onlyActivity();
        self::assertInstanceOf(DiscountCodeSeriesRemovedActivityEvent::class, $activity);
        self::assertSame(CommerceAdminKeys::RESOURCE_KEY_DISCOUNT_SERIES, $activity->getResourceKey());
        self::assertSame($series->getUuid(), $activity->getResourceId());
        self::assertSame('Members', $activity->getResourceTitle());
        self::assertSame(CommerceAdminKeys::SECURITY_CONTEXT, $activity->getResourceSecurityContext());
    }

    public function testDeletingAFailedMessageIsLogged(): void
    {
        self::getContainer()->set(MessageQueueInterface::class, new class() implements MessageQueueInterface {
            public function queuedCount(): int
            {
                return 0;
            }

            public function failedCount(): int
            {
                return 1;
            }

            public function failedMessages(int $limit): array
            {
                return [];
            }

            public function retry(string $id): bool
            {
                return false;
            }

            public function remove(string $id): bool
            {
                return $id === '42';
            }
        });

        $this->client->request('DELETE', '/admin/api/fw/processing/failed-messages/42');

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $activity = $this->onlyActivity();
        self::assertInstanceOf(FailedMessageRemovedActivityEvent::class, $activity);
        self::assertSame(ProcessingAdminKeys::RESOURCE_KEY_FAILED_MESSAGES, $activity->getResourceKey());
        self::assertSame('42', $activity->getResourceId());
        self::assertSame(ProcessingAdminKeys::SECURITY_CONTEXT, $activity->getResourceSecurityContext());
    }

    public function testAFailedMessageThatIsGoneIsNotLogged(): void
    {
        $this->expectOutputRegex('/NotFoundHttpException/');

        $this->client->request('DELETE', '/admin/api/fw/processing/failed-messages/unknown');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertSame([], $this->collector()->collected);
    }

    private function onlyActivity(): DomainEvent
    {
        $collected = $this->collector()->collected;
        self::assertCount(1, $collected);

        return $collected[0];
    }

    private function collector(): RecordingDomainEventCollector
    {
        $collector = self::getContainer()->get(RecordingDomainEventCollector::class);
        self::assertInstanceOf(RecordingDomainEventCollector::class, $collector);

        return $collector;
    }
}
