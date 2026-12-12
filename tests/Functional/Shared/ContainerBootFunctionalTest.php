<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional\Shared;

use Yiggle\Hive\Submission\Application\Export\SubmissionCsvExporter;
use Yiggle\Hive\Tests\Functional\FunctionalTestCase;

final class ContainerBootFunctionalTest extends FunctionalTestCase
{
    public function testContainerCompilesAndCoreServicesExist(): void
    {
        $c = static::getContainer();

        self::assertTrue($c->has('doctrine.orm.entity_manager'));
        self::assertTrue($c->has(SubmissionCsvExporter::class));
        self::assertSame(50, $c->getParameter('yiggle_hive.limits.max_repeatable_rows'));
    }

    public function testSenderAndMollieDefaultToTheEnvironmentWithoutAConfigFile(): void
    {
        $_ENV['YIGGLE_HIVE_DEFAULT_FROM_EMAIL'] = 'forms@example.test';
        $_ENV['YIGGLE_HIVE_MOLLIE_API_KEY'] = 'test_key';
        try {
            $c = static::getContainer();

            self::assertSame('forms@example.test', $c->getParameter('yiggle_hive.notifiers.email.default_from_email'));
            self::assertSame('Yiggle Hive', $c->getParameter('yiggle_hive.notifiers.email.default_from_name'));
            self::assertSame('test_key', $c->getParameter('yiggle_hive.payment.mollie.api_key'));
            self::assertNull($c->getParameter('yiggle_hive.payment.mollie.webhook_url_base'));
        } finally {
            unset($_ENV['YIGGLE_HIVE_DEFAULT_FROM_EMAIL'], $_ENV['YIGGLE_HIVE_MOLLIE_API_KEY']);
        }
    }

    public function testWithoutTheEnvironmentTheSenderIsThePlaceholderTheSetupCheckWarnsAbout(): void
    {
        $c = static::getContainer();

        self::assertSame('noreply@domain.tld', $c->getParameter('yiggle_hive.notifiers.email.default_from_email'));
        self::assertNull($c->getParameter('yiggle_hive.payment.mollie.api_key'));
    }
}
