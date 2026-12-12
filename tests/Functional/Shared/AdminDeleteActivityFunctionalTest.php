<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Shared;

use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Discount\Application\Admin\DiscountAdminKeys;
use Yiggle\Hive\Discount\Domain\Model\DiscountCode;
use Yiggle\Hive\Discount\Domain\Model\DiscountCodeSeries;
use Yiggle\Hive\Discount\Domain\Model\DiscountType;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Activity\DiscountCodeRemovedActivityEvent;
use Yiggle\Hive\Discount\Infrastructure\Sulu\Activity\DiscountCodeSeriesRemovedActivityEvent;
use Yiggle\Hive\Payment\Application\Admin\PaymentAdminKeys;
use Yiggle\Hive\Processing\Application\Admin\ProcessingAdminKeys;
use Yiggle\Hive\Processing\Application\Queue\MessageQueueInterface;
use Yiggle\Hive\Processing\Infrastructure\Sulu\Activity\FailedMessageRemovedActivityEvent;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;
use Yiggle\Hive\Tests\Support\Shared\RecordingDomainEventCollector;

/**
 * Every admin delete writes an activity entry. Forms and submissions are covered by their own trash and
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
        $code = new DiscountCode()->changeCode('SUMMER')->changeType(DiscountType::Fixed)->changeValue(500);
        $this->em->persist($code);
        $this->em->flush();

        $this->client->request('DELETE', '/admin/api/hive/discount-codes/' . $code->getUuid());

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $activity = $this->onlyActivity();
        self::assertInstanceOf(DiscountCodeRemovedActivityEvent::class, $activity);
        self::assertSame('removed', $activity->getEventType());
        self::assertSame(DiscountAdminKeys::RESOURCE_KEY_DISCOUNT_CODES, $activity->getResourceKey());
        self::assertSame($code->getUuid(), $activity->getResourceId());
        self::assertSame('SUMMER', $activity->getResourceTitle());
        self::assertSame(PaymentAdminKeys::SECURITY_CONTEXT, $activity->getResourceSecurityContext());
    }

    public function testDeletingADiscountCodeSeriesIsLoggedOnce(): void
    {
        $series = new DiscountCodeSeries()->rename('Members')->changeType(DiscountType::Fixed)->changeValue(500);
        $this->em->persist($series);
        $this->em->persist($series->newCode('MEMBER-1'));
        $this->em->persist($series->newCode('MEMBER-2'));
        $this->em->flush();

        $this->client->request('DELETE', '/admin/api/hive/discount-code-series/' . $series->getUuid());

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $activity = $this->onlyActivity();
        self::assertInstanceOf(DiscountCodeSeriesRemovedActivityEvent::class, $activity);
        self::assertSame(DiscountAdminKeys::RESOURCE_KEY_DISCOUNT_SERIES, $activity->getResourceKey());
        self::assertSame($series->getUuid(), $activity->getResourceId());
        self::assertSame('Members', $activity->getResourceTitle());
        self::assertSame(PaymentAdminKeys::SECURITY_CONTEXT, $activity->getResourceSecurityContext());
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

        $this->client->request('DELETE', '/admin/api/hive/processing/failed-messages/42');

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $activity = $this->onlyActivity();
        self::assertInstanceOf(FailedMessageRemovedActivityEvent::class, $activity);
        self::assertSame(ProcessingAdminKeys::RESOURCE_KEY_FAILED_MESSAGES, $activity->getResourceKey());
        self::assertSame('42', $activity->getResourceId());
        self::assertSame(ProcessingAdminKeys::SECURITY_CONTEXT, $activity->getResourceSecurityContext());
    }

    public function testAFailedMessageThatIsGoneIsNotLogged(): void
    {
        $this->expectLoggedErrors('/NotFoundHttpException/');

        $this->client->request('DELETE', '/admin/api/hive/processing/failed-messages/unknown');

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
