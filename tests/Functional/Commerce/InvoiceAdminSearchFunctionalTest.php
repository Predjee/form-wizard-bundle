<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Commerce;

use CmsIg\Seal\EngineInterface;
use CmsIg\Seal\Reindex\ReindexConfig;
use CmsIg\Seal\Search\Condition\Condition;
use Psr\EventDispatcher\EventDispatcherInterface;
use Yiggle\FormWizardBundle\Commerce\Application\Admin\CommerceAdminKeys;
use Yiggle\FormWizardBundle\Commerce\Domain\Event\InvoiceIssuedEvent;
use Yiggle\FormWizardBundle\Commerce\Domain\Model\Invoice;
use Yiggle\FormWizardBundle\Commerce\Infrastructure\Sulu\Search\AdminInvoiceReindexProvider;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Submission\Application\Admin\SubmissionAdminKeys;
use Yiggle\FormWizardBundle\Submission\Domain\Model\WizardSubmission;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Kernel\SearchTestKernel;
use Yiggle\FormWizardBundle\Tests\Support\Commerce\InvoiceFixtures;

/**
 * FW-989c: invoice and credit note numbers are found in the admin search and open the submission in the inbox.
 */
final class InvoiceAdminSearchFunctionalTest extends FunctionalTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->engine()->createSchema();
        $this->client->disableReboot();
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (isset($this->em)) {
            $this->engine()->dropSchema();
        }
        parent::tearDown();
    }

    public function testInvoicesAreAnAdminSearchResourceOpeningTheInbox(): void
    {
        /** @var array<string, array<string, mixed>> $resources */
        $resources = self::getContainer()->getParameter('sulu_search.admin_resources');

        self::assertSame([
            'name' => SubmissionAdminKeys::INBOX_VIEW,
            'resultToRoute' => [
                'metadata.formId' => 'id',
                'metadata.submissionId' => 'submission',
            ],
            'resultToRouteName' => [],
        ], $resources[CommerceAdminKeys::RESOURCE_KEY_INVOICES]['route'] ?? null);
        self::assertSame(SubmissionAdminKeys::SECURITY_CONTEXT, $resources[CommerceAdminKeys::RESOURCE_KEY_INVOICES]['securityContext'] ?? null);
    }

    public function testAnIssuedInvoiceIsFoundByNumberUntilItsSubmissionIsDeleted(): void
    {
        $invoice = $this->issueInvoice('2027-00042');

        $documents = $this->search('2027-00042');
        self::assertCount(1, $documents);
        self::assertSame('fw_invoices__' . $invoice->getId(), $documents[0]['id']);
        self::assertSame('2027-00042', $documents[0]['title']);
        self::assertSame([
            'formId' => 'search-form',
            'submissionId' => 'search-submission',
        ], $documents[0]['metadata']);

        $submission = $this->em->find(WizardSubmission::class, 'search-submission');
        self::assertNotNull($submission);
        $this->em->remove($submission);
        $this->em->flush();

        self::assertSame([], $this->search('2027-00042'));
    }

    public function testFullReindexLeavesInvoicesWithoutSubmissionOut(): void
    {
        $this->issueInvoice('2027-00007');
        $this->em->getConnection()->executeStatement('UPDATE fw_invoices SET order_id = NULL');
        $this->em->clear();

        $provider = self::getContainer()->get(AdminInvoiceReindexProvider::class);
        self::assertInstanceOf(AdminInvoiceReindexProvider::class, $provider);
        $this->engine()->reindex([$provider], ReindexConfig::create()->withIndex('admin')->withDropIndex(true));

        self::assertSame([], $this->search('2027-00007'));
        self::assertSame(0, $provider->total());
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return SearchTestKernel::class;
    }

    private function issueInvoice(string $number): Invoice
    {
        $form = new WizardForm('search-form');
        $submission = new WizardSubmission('search-submission');
        $submission->setForm($form);
        $order = InvoiceFixtures::order($submission);
        $invoice = Invoice::forOrder($order, InvoiceFixtures::completeShop(), $number, new \DateTimeImmutable('2027-03-01'));
        foreach ([$form, $submission, $order, $invoice] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();

        $dispatcher = self::getContainer()->get(EventDispatcherInterface::class);
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->dispatch(new InvoiceIssuedEvent($invoice));

        return $invoice;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function search(string $query): array
    {
        $documents = [];
        foreach ($this->engine()->createSearchBuilder('admin')
            ->addFilter(Condition::search($query))
            ->addFilter(Condition::equal('resourceKey', CommerceAdminKeys::RESOURCE_KEY_INVOICES))
            ->getResult() as $document) {
            $documents[] = $document;
        }

        return $documents;
    }

    private function engine(): EngineInterface
    {
        $engine = self::getContainer()->get('cmsig_seal.engine.default');
        self::assertInstanceOf(EngineInterface::class, $engine);

        return $engine;
    }
}
