<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Integration\Submission\Infrastructure\Doctrine;

use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Application\Provider\WizardFormProviderInterface;
use Yiggle\FormWizardBundle\Submission\Domain\Model\BaseWizardSubmission;
use Yiggle\FormWizardBundle\Submission\Domain\Model\SubmissionStatus;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Integration\IntegrationTestCase;

final class DoctrineWizardFormProviderTest extends IntegrationTestCase
{
    private WizardFormProviderInterface $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $provider = self::getContainer()->get(WizardFormProviderInterface::class);
        self::assertInstanceOf(WizardFormProviderInterface::class, $provider);
        $this->provider = $provider;
    }

    public function testFormsAreOrderedByTitleAndCanBeLimitedToPublished(): void
    {
        $this->form('f-b', 'Bravo');
        $this->form('f-a', 'Alpha');
        $this->form('f-c', 'Charlie', published: false);
        $this->em->flush();
        $this->em->clear();

        self::assertSame(['f-a', 'f-b', 'f-c'], $this->uuids($this->provider->getForms()));
        self::assertSame(['f-a', 'f-b'], $this->uuids($this->provider->getForms(publishedOnly: true)));
        self::assertSame('Bravo', $this->provider->getForm('f-b')?->getTitle());
        self::assertNull($this->provider->getForm('unknown'));
    }

    public function testSubmissionsAreScopedToTheFormNewestFirstAndFilteredByStatus(): void
    {
        $form = $this->form('f1', 'Form');
        $other = $this->form('f2', 'Other');
        $this->submission('s-old', $form, SubmissionStatus::Completed, '-3 days');
        $this->submission('s-mid', $form, SubmissionStatus::AwaitingPayment, '-2 days');
        $this->submission('s-new', $form, SubmissionStatus::Completed, '-1 day');
        $this->submission('s-other', $other, SubmissionStatus::Completed, 'now');
        $this->em->flush();
        $this->em->clear();

        self::assertSame(['s-new', 's-mid', 's-old'], $this->uuids($this->provider->getSubmissions('f1')));
        self::assertSame(['s-new', 's-old'], $this->uuids($this->provider->getSubmissions('f1', [SubmissionStatus::Completed])));
        self::assertSame(['s-mid'], $this->uuids($this->provider->getSubmissions('f1', limit: 1, offset: 1)));
        self::assertSame([], $this->provider->getSubmissions('unknown'));

        self::assertSame(3, $this->provider->countSubmissions('f1'));
        self::assertSame(1, $this->provider->countSubmissions('f1', [SubmissionStatus::AwaitingPayment]));
        self::assertSame(0, $this->provider->countSubmissions('unknown'));

        self::assertSame('f1', $this->provider->getSubmission('s-mid')?->getForm()->getUuid());
        self::assertNull($this->provider->getSubmission('unknown'));
    }

    public function testOutOfRangeLimitAndOffsetAreClamped(): void
    {
        $form = $this->form('f1', 'Form');
        $this->submission('s-old', $form, SubmissionStatus::Completed, '-2 days');
        $this->submission('s-new', $form, SubmissionStatus::Completed, '-1 day');
        $this->em->flush();
        $this->em->clear();

        self::assertSame(['s-new'], $this->uuids($this->provider->getSubmissions('f1', limit: 0)));
        self::assertSame(['s-new', 's-old'], $this->uuids($this->provider->getSubmissions('f1', offset: -5)));
    }

    private function form(string $uuid, string $title, bool $published = true): WizardForm
    {
        $form = new WizardForm($uuid);
        $form->setTitle($title);
        $form->setPublished($published);
        $this->em->persist($form);

        return $form;
    }

    private function submission(string $uuid, WizardForm $form, SubmissionStatus $status, string $createdAt): void
    {
        $submission = new WizardSubmission($uuid);
        $submission->setForm($form);
        $submission->setStatus($status);
        new \ReflectionProperty(BaseWizardSubmission::class, 'createdAt')->setValue($submission, new \DateTimeImmutable($createdAt));
        $this->em->persist($submission);
    }

    /**
     * @param list<WizardForm|WizardSubmission|object> $items
     * @return list<string>
     */
    private function uuids(array $items): array
    {
        return array_map(static fn (object $item): string => method_exists($item, 'getUuid') ? (string) $item->getUuid() : '', $items);
    }
}
