<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use CmsIg\Seal\EngineInterface;
use CmsIg\Seal\Reindex\ReindexConfig;
use CmsIg\Seal\Reindex\ReindexProviderInterface;
use CmsIg\Seal\Search\Condition\Condition;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminKeys;
use Yiggle\FormWizardBundle\Form\Application\Admin\FormAdminPermissions;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Form\Infrastructure\Sulu\Search\AdminFormReindexProvider;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Kernel\SearchTestKernel;

/**
 * Forms are found by title in Sulu's admin search and leave it when they are trashed.
 */
final class FormAdminSearchFunctionalTest extends FunctionalTestCase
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

    public function testFormsAreAnAdminSearchResourceOpeningTheEditView(): void
    {
        /** @var array<string, array<string, mixed>> $resources */
        $resources = self::getContainer()->getParameter('sulu_search.admin_resources');

        self::assertSame([
            'name' => 'yiggle_form_wizard.form.forms',
            'icon' => 'su-forms',
            'route' => [
                'name' => FormAdminKeys::EDIT_VIEW,
                'resultToRoute' => [
                    'resourceId' => 'id',
                ],
                'resultToRouteName' => [],
            ],
            'securityContext' => FormAdminPermissions::SECURITY_CONTEXT,
            'contexts' => [],
        ], $resources[FormAdminKeys::RESOURCE_KEY] ?? null);
    }

    public function testCreatedFormIsFoundByTitleAndTrashedFormIsNot(): void
    {
        $uuid = $this->createInAdmin('Summer camp registration');

        self::assertEquals([[
            'id' => 'fw_forms__' . $uuid,
            'resourceKey' => FormAdminKeys::RESOURCE_KEY,
            'resourceId' => $uuid,
            'title' => 'Summer camp registration',
            'securityContext' => FormAdminPermissions::SECURITY_CONTEXT,
        ]], $this->search('camp'));

        $this->client->request('PUT', '/admin/api/fw/forms/' . $uuid, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: '{"title":"Winter camp registration"}');
        self::assertResponseIsSuccessful();
        self::assertSame(['Winter camp registration'], array_column($this->search('camp'), 'title'));

        $this->client->request('DELETE', '/admin/api/fw/forms/' . $uuid);
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        self::assertSame([], $this->search('camp'));
    }

    public function testFullReindexLeavesTrashedFormsOut(): void
    {
        $this->persistForm('kept', 'Kept survey');
        $trashed = $this->persistForm('trashed', 'Trashed survey');
        $trashed->moveToTrash(new \DateTimeImmutable());
        $this->em->flush();

        /** @var ReindexProviderInterface $provider */
        $provider = self::getContainer()->get(AdminFormReindexProvider::class);
        $this->engine()->reindex([$provider], ReindexConfig::create()->withIndex('admin')->withDropIndex(true));

        self::assertSame(['Kept survey'], array_column($this->search('survey'), 'title'));
        self::assertSame(1, $provider->total());
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return SearchTestKernel::class;
    }

    private function createInAdmin(string $title): string
    {
        $this->client->request('POST', '/admin/api/fw/forms', server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode([
            'title' => $title,
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $data = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertIsString($data['id'] ?? null);

        return $data['id'];
    }

    private function persistForm(string $uuid, string $title): WizardForm
    {
        $form = new WizardForm($uuid);
        $form->setTitle($title);
        $this->em->persist($form);
        $this->em->flush();

        return $form;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function search(string $query): array
    {
        $documents = [];
        foreach ($this->engine()->createSearchBuilder('admin')
            ->addFilter(Condition::search($query))
            ->addFilter(Condition::equal('resourceKey', FormAdminKeys::RESOURCE_KEY))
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
