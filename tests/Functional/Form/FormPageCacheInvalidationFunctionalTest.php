<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Form;

use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Sulu\Bundle\TrashBundle\Domain\Repository\TrashItemRepositoryInterface;
use Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm;
use Yiggle\FormWizardBundle\Tests\Functional\FunctionalTestCase;
use Yiggle\FormWizardBundle\Tests\Support\Shared\RecordingCacheManager;

/**
 * ADR 018: saving, trashing and restoring a form clears the cached pages that show it.
 */
final class FormPageCacheInvalidationFunctionalTest extends FunctionalTestCase
{
    private const string ID = '3f6a2c81-9d4e-4b57-a1c0-8e2d5f7b9a46';

    public function testSavingTheFormClearsItsPages(): void
    {
        $this->persistForm();

        $this->client->request('GET', '/admin/api/fw/forms/' . self::ID);
        self::assertResponseIsSuccessful();
        $form = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($form);

        $this->client->request('PUT', '/admin/api/fw/forms/' . self::ID, server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode([
            ...$form,
            'title' => 'Renamed',
            'status' => 'draft',
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();

        self::assertSame([['fw_forms', self::ID]], $this->cacheManager()->invalidatedReferences);
    }

    public function testTrashingAndRestoringTheFormClearItsPages(): void
    {
        $this->persistForm();

        $this->client->request('DELETE', '/admin/api/fw/forms/' . self::ID);
        self::assertResponseIsSuccessful();
        self::assertSame([['fw_forms', self::ID]], $this->cacheManager()->invalidatedReferences);

        $trashItems = self::getContainer()->get(TrashItemRepositoryInterface::class);
        self::assertInstanceOf(TrashItemRepositoryInterface::class, $trashItems);
        $trashManager = self::getContainer()->get(TrashManagerInterface::class);
        self::assertInstanceOf(TrashManagerInterface::class, $trashManager);
        $trashManager->restore($trashItems->getOneBy([
            'resourceKey' => 'fw_forms',
            'resourceId' => self::ID,
        ]));

        self::assertSame([['fw_forms', self::ID], ['fw_forms', self::ID]], $this->cacheManager()->invalidatedReferences);
    }

    private function persistForm(): void
    {
        $this->client->disableReboot();
        $form = new WizardForm(self::ID);
        $form->setTitle('Cached form');
        $this->em->persist($form);
        $this->em->flush();
    }

    private function cacheManager(): RecordingCacheManager
    {
        $cacheManager = self::getContainer()->get(RecordingCacheManager::class);
        self::assertInstanceOf(RecordingCacheManager::class, $cacheManager);

        return $cacheManager;
    }
}
