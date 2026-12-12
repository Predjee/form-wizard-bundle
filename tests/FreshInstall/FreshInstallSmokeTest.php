<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\FreshInstall;

use Doctrine\ORM\EntityManagerInterface;
use Sulu\Bundle\TestBundle\Testing\SuluTestCase;
use Symfony\Component\HttpFoundation\Response;
use Yiggle\Hive\Submission\Domain\Model\Submission;
use Yiggle\Hive\Tests\Support\Submission\WebsiteFlowWalker;

/**
 * Runs inside a freshly installed Sulu skeleton, not in the bundle's own suite (see
 * .github/workflows/fresh-install.yml): an editor creates a published form in the admin, a visitor submits it.
 */
final class FreshInstallSmokeTest extends SuluTestCase
{
    private const string STEP = '0192e7a0-0000-7000-8000-00000000f921';

    public function testAFormCreatedInTheAdminTakesASubmissionOnTheWebsite(): void
    {
        $admin = self::createAuthenticatedClient();
        $admin->request('POST', '/admin/api/hive/forms', server: [
            'CONTENT_TYPE' => 'application/json',
        ], content: json_encode([
            'title' => 'Fresh install',
            'status' => 'online',
            'steps' => [[
                'id' => self::STEP,
                'type' => 'step',
                'title' => 'Contact',
                'fields' => [
                    [
                        'type' => 'text',
                        'name' => 'fullName',
                        'label' => 'Full name',
                        'required' => true,
                    ],
                    [
                        'type' => 'email',
                        'name' => 'email',
                        'label' => 'Email',
                        'required' => true,
                    ],
                ],
            ]],
        ], \JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(Response::HTTP_CREATED, (string) $admin->getResponse()->getContent());
        $body = json_decode((string) $admin->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertIsString($body['id'] ?? null);
        $formId = $body['id'];

        self::ensureKernelShutdown();
        $website = self::createWebsiteClient();
        $website->disableReboot();
        $target = new WebsiteFlowWalker($website)->complete($formId, [
            self::STEP => [
                'fullName' => 'Ada Lovelace',
                'email' => 'ada@example.com',
            ],
        ]);
        self::assertStringEndsWith('/_hive/form/' . $formId, $target);

        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        $submissions = $em->getRepository(Submission::class)->findAll();
        self::assertCount(1, $submissions);
        self::assertSame($formId, $submissions[0]->getForm()->getUuid());
    }
}
