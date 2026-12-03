<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Shared;

use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use League\Flysystem\FilesystemOperator;
use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\DiscountCode;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Shared\RecordingDomainEventCollector;

/**
 * Admin writes go over sulu_message_bus and are only written by Sulu's flush middleware (ADR 003): these requests
 * would leave the database untouched if a controller forgot the EnableFlushStamp.
 */
final class AdminWriteMessagesFunctionalTest extends FunctionalTestCase
{
    public function testFormCreateModifyAndRemoveAreWritten(): void
    {
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Created',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $this->json()['id'];
        self::assertIsString($id);
        self::assertSame('Created', $this->storedForm($id)?->getTitle());

        $this->send('PUT', '/admin/api/fw/forms/' . $id, [
            'title' => 'Modified',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame('Modified', $this->storedForm($id)?->getTitle());

        $this->send('DELETE', '/admin/api/fw/forms/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertTrue($this->storedForm($id)?->isTrashed(), 'Removing goes to the trash (ADR 004).');

        $activity = static::getContainer()->get(RecordingDomainEventCollector::class);
        self::assertInstanceOf(RecordingDomainEventCollector::class, $activity);
        self::assertSame(
            [['created', 'Created'], ['modified', 'Modified'], ['removed', 'Modified']],
            array_map(
                static fn (DomainEvent $event): array => [$event->getEventType(), $event->getResourceTitle()],
                $activity->collected,
            ),
        );
        foreach ($activity->collected as $event) {
            self::assertSame('fw_forms', $event->getResourceKey());
            self::assertSame($id, $event->getResourceId());
        }
    }

    /**
     * Sulu's single select sends the numeric retention choices as numbers, "default" as a string.
     */
    public function testRetentionIsAcceptedAsNumberOrString(): void
    {
        $this->send('POST', '/admin/api/fw/forms', [
            'title' => 'Retention',
            'retentionMonths' => 6,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $this->json()['id'];
        self::assertIsString($id);
        self::assertSame(6, $this->storedForm($id)?->getRetentionMonths());

        $this->send('PUT', '/admin/api/fw/forms/' . $id, [
            'title' => 'Retention',
            'retentionMonths' => 0,
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame(0, $this->storedForm($id)?->getRetentionMonths());

        $this->send('PUT', '/admin/api/fw/forms/' . $id, [
            'title' => 'Retention',
            'retentionMonths' => 'default',
        ]);
        self::assertResponseIsSuccessful();
        self::assertNull($this->storedForm($id)?->getRetentionMonths());
    }

    public function testModifyingAnUnknownFormIsNotFound(): void
    {
        $this->send('PUT', '/admin/api/fw/forms/0192e7a0-0000-7000-8000-00000000dead', [
            'title' => 'Ghost',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testDiscountCodeCreateModifyAndRemoveAreWritten(): void
    {
        $this->send('POST', '/admin/api/fw/discount-codes', [
            'code' => 'spring',
            'type' => 'percentage',
            'value' => '10',
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $id = $this->json()['id'];
        self::assertIsString($id);
        self::assertSame(10, $this->storedCode($id)?->getValue());

        $this->send('PUT', '/admin/api/fw/discount-codes/' . $id, [
            'code' => 'spring',
            'type' => 'percentage',
            'value' => '25',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSame(25, $this->storedCode($id)?->getValue());

        $this->send('DELETE', '/admin/api/fw/discount-codes/' . $id);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertNull($this->storedCode($id));
    }

    public function testInvalidDiscountCodeIsRejectedAndNotWritten(): void
    {
        $this->client->catchExceptions(false);
        try {
            $this->send('POST', '/admin/api/fw/discount-codes', [
                'code' => 'x',
                'value' => '10',
            ]);
            self::fail('An invalid code must be rejected.');
        } catch (BadRequestHttpException) {
        }

        $this->em->clear();
        self::assertSame([], $this->em->getRepository(DiscountCode::class)->findAll());
    }

    public function testSubmissionModifyAndRemoveAreWrittenAndLogged(): void
    {
        $this->storeSubmissionWithFile();

        $this->send('PUT', '/admin/api/fw/submissions/sub', [
            'handled' => true,
            'internalNote' => ' Called back ',
        ]);
        self::assertResponseIsSuccessful();
        $stored = $this->storedSubmission('sub');
        self::assertNotNull($stored?->getHandledAt());
        self::assertSame('Called back', $stored->getInternalNote());

        $this->send('DELETE', '/admin/api/fw/submissions/sub');
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertNull($this->storedSubmission('sub'));
        self::assertFalse($this->filesystem()->fileExists('submissions/sub/upload.txt'));

        $activity = static::getContainer()->get(RecordingDomainEventCollector::class);
        self::assertInstanceOf(RecordingDomainEventCollector::class, $activity);
        self::assertSame(
            [['fw_submissions', 'modified', 'sub', 'Walk'], ['fw_submissions', 'removed', 'sub', 'Walk']],
            array_map(
                static fn (DomainEvent $event): array => [$event->getResourceKey(), $event->getEventType(), $event->getResourceId(), $event->getResourceTitle()],
                $activity->collected,
            ),
        );
    }

    public function testFailingSubmissionDeleteKeepsTheFiles(): void
    {
        $this->storeSubmissionWithFile();
        $this->em->getEventManager()->addEventListener(Events::onFlush, new class() {
            public function onFlush(OnFlushEventArgs $args): void
            {
                if ($args->getObjectManager()->getUnitOfWork()->getScheduledEntityDeletions() !== []) {
                    throw new \RuntimeException('Database delete failed.');
                }
            }
        });

        $this->client->catchExceptions(false);
        try {
            $this->send('DELETE', '/admin/api/fw/submissions/sub');
            self::fail('The failing flush must surface.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Database delete failed.', $exception->getMessage());
        }

        self::assertTrue($this->filesystem()->fileExists('submissions/sub/upload.txt'));
        self::assertSame(1, $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM fw_submission WHERE uuid = ?', ['sub']));
    }

    public function testModifyingAnUnknownSubmissionIsNotFound(): void
    {
        $this->expectOutputRegex('/NotFoundHttpException.*\\n.*NotFoundHttpException/');
        $this->send('PUT', '/admin/api/fw/submissions/missing', [
            'handled' => true,
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->send('DELETE', '/admin/api/fw/submissions/missing');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    private function storeSubmissionWithFile(): void
    {
        $form = new WizardForm('walk');
        $form->setTitle('Walk');
        $submission = new WizardSubmission('sub');
        $submission->setForm($form);
        $this->em->persist($form);
        $this->em->persist($submission);
        $this->em->flush();
        $this->filesystem()->write('submissions/sub/upload.txt', 'contents');
    }

    private function storedSubmission(string $uuid): ?WizardSubmission
    {
        $this->em->clear();

        return $this->em->find(WizardSubmission::class, $uuid);
    }

    private function filesystem(): FilesystemOperator
    {
        $filesystem = self::getContainer()->get('yiggle_form_wizard.uploads.filesystem');
        self::assertInstanceOf(FilesystemOperator::class, $filesystem);

        return $filesystem;
    }

    /**
     * @param array<string, mixed>|null $payload
     */
    private function send(string $method, string $uri, ?array $payload = null): void
    {
        $this->client->disableReboot();
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: $payload === null ? null : json_encode($payload, \JSON_THROW_ON_ERROR));
    }

    /**
     * Reads past the identity map, so only what was flushed counts.
     */
    private function storedForm(string $id): ?WizardForm
    {
        $this->em->clear();

        return $this->em->find(WizardForm::class, $id);
    }

    private function storedCode(string $id): ?DiscountCode
    {
        $this->em->clear();

        return $this->em->find(DiscountCode::class, $id);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }
}
