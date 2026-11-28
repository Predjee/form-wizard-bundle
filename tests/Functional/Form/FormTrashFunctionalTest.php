<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use League\Flysystem\FilesystemOperator;
use Sulu\Bundle\ActivityBundle\Domain\Event\DomainEvent;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Sulu\Bundle\TrashBundle\Domain\Model\TrashItemInterface;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Domain\Repository\WizardFormRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\WizardFormRemovedActivityEvent;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Activity\WizardFormRestoredActivityEvent;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Trash\RestoredWizardForm;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Shared\InMemoryTrashItemRepository;
use Yiggle\FormWizardBundle\Tests\Support\Shared\RecordingDomainEventCollector;

/**
 * ADR 004 §3: removing a form in the admin trashes it with its data in place; restoring brings it back, removing the
 * trash item deletes it with its submissions and files.
 *
 * The admin list filters trashed forms in Sulu's list builder, which the test kernel does not load.
 */
final class FormTrashFunctionalTest extends FunctionalTestCase
{
    public function testRemovedFormIsHiddenAndKeepsItsData(): void
    {
        $this->seed();

        $this->removeInAdmin('trashed');

        $form = $this->em->find(WizardForm::class, 'trashed');
        self::assertNotNull($form);
        self::assertTrue($form->isTrashed());
        self::assertSame(['gone-1', 'gone-2', 'stays'], $this->submissionUuids());
        self::assertTrue($this->filesystem()->fileExists('submissions/gone-1/file'));
        self::assertSame('trashed', $this->trashItem()->getResourceId());
        self::assertSame('Form trashed', $this->trashItem()->getTranslation(null, true)->getTitle());
        self::assertInstanceOf(WizardFormRemovedActivityEvent::class, $this->lastActivity());

        $forms = $this->forms();
        self::assertNull($forms->findByUuid('trashed'));
        self::assertNull($forms->findWithStructure('trashed'));
        self::assertSame(['kept'], $this->uuids($forms->findByUuids(['trashed', 'kept'])));
        self::assertSame(['kept'], $this->uuids($forms->findAll()));
        self::assertSame(['kept', 'trashed'], $this->uuids($forms->findAllIncludingTrashed()));
        self::assertSame($form, $forms->findTrashedByUuid('trashed'));
        self::assertNull($forms->findTrashedByUuid('kept'));

        $this->client->request('GET', '/admin/api/fw/forms/trashed');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->client->request('GET', '/test-wizard/trashed');
        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $this->client->request('DELETE', '/admin/api/fw/forms/trashed');
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertCount(1, $this->trashItems()->items, 'Removing a trashed form again stores no second trash item.');
    }

    public function testRestoringBringsTheFormBack(): void
    {
        $this->seed();
        $this->removeInAdmin('trashed');

        $restored = $this->trashManager()->restore($this->trashItem());
        $this->em->flush();
        $this->em->clear();

        self::assertEquals(new RestoredWizardForm('trashed'), $restored);
        self::assertSame([], $this->trashItems()->items);
        self::assertInstanceOf(WizardFormRestoredActivityEvent::class, $this->lastActivity());
        self::assertFalse($this->forms()->findByUuid('trashed')?->isTrashed() ?? true);
        self::assertSame(['gone-1', 'gone-2', 'stays'], $this->submissionUuids());
        self::assertTrue($this->filesystem()->fileExists('submissions/gone-1/file'));

        $this->client->request('GET', '/admin/api/fw/forms/trashed');
        self::assertResponseIsSuccessful();
    }

    public function testRemovingTheTrashItemDeletesTheFormWithItsSubmissionsAndFiles(): void
    {
        $this->seed();
        $this->removeInAdmin('trashed');

        $this->trashManager()->remove($this->trashItem());
        $this->em->flush();
        $this->em->clear();

        self::assertSame([], $this->trashItems()->items);
        self::assertNull($this->em->find(WizardForm::class, 'trashed'));
        self::assertSame(['stays'], $this->submissionUuids());
        self::assertFalse($this->filesystem()->fileExists('submissions/gone-1/file'));
        self::assertTrue($this->filesystem()->fileExists('submissions/stays/file'));
    }

    private function seed(): void
    {
        $this->client->disableReboot();
        $trashed = $this->persistForm('trashed');
        $kept = $this->persistForm('kept');
        $this->persistSubmission($trashed, 'gone-1');
        $this->persistSubmission($trashed, 'gone-2');
        $this->persistSubmission($kept, 'stays');
        $this->filesystem()->write('submissions/gone-1/file', 'content');
        $this->filesystem()->write('submissions/stays/file', 'content');
    }

    private function removeInAdmin(string $uuid): void
    {
        $this->client->request('DELETE', '/admin/api/fw/forms/' . $uuid);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->em->clear();
    }

    private function persistForm(string $uuid): WizardForm
    {
        $form = new WizardForm($uuid);
        $form->setTitle('Form ' . $uuid);
        $this->em->persist($form);
        $this->em->flush();

        return $form;
    }

    private function persistSubmission(WizardForm $form, string $uuid): void
    {
        $submission = new WizardSubmission($uuid);
        $submission->setForm($form);
        $submission->setStatus(SubmissionStatus::Completed);
        $this->em->persist($submission);
        $this->em->flush();
    }

    /**
     * @return list<string>
     */
    private function submissionUuids(): array
    {
        $uuids = array_map(
            static fn (WizardSubmission $submission): string => $submission->getUuid(),
            $this->em->getRepository(WizardSubmission::class)->findAll(),
        );
        sort($uuids);

        return $uuids;
    }

    /**
     * @param list<\Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface> $forms
     * @return list<string>
     */
    private function uuids(array $forms): array
    {
        $uuids = array_map(static fn (\Yiggle\FormWizardBundle\Form\Domain\Model\WizardFormInterface $form): string => $form->getUuid(), $forms);
        sort($uuids);

        return $uuids;
    }

    private function trashItem(): TrashItemInterface
    {
        return $this->trashItems()->getOneBy([
            'resourceKey' => 'fw_forms',
            'resourceId' => 'trashed',
        ]);
    }

    private function lastActivity(): ?DomainEvent
    {
        $collector = self::getContainer()->get(RecordingDomainEventCollector::class);
        self::assertInstanceOf(RecordingDomainEventCollector::class, $collector);
        $events = array_values(array_filter(
            $collector->collected,
            static fn (DomainEvent $event): bool => $event->getResourceKey() === 'fw_forms',
        ));

        return $events === [] ? null : $events[\count($events) - 1];
    }

    private function forms(): WizardFormRepositoryInterface
    {
        $forms = self::getContainer()->get(WizardFormRepositoryInterface::class);
        self::assertInstanceOf(WizardFormRepositoryInterface::class, $forms);

        return $forms;
    }

    private function trashManager(): TrashManagerInterface
    {
        $manager = self::getContainer()->get(TrashManagerInterface::class);
        self::assertInstanceOf(TrashManagerInterface::class, $manager);

        return $manager;
    }

    private function trashItems(): InMemoryTrashItemRepository
    {
        $repository = self::getContainer()->get(InMemoryTrashItemRepository::class);
        self::assertInstanceOf(InMemoryTrashItemRepository::class, $repository);

        return $repository;
    }

    private function filesystem(): FilesystemOperator
    {
        $filesystem = self::getContainer()->get('yiggle_form_wizard.uploads.filesystem');
        self::assertInstanceOf(FilesystemOperator::class, $filesystem);

        return $filesystem;
    }
}
