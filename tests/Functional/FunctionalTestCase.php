<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Yiggle\Hive\Tests\Kernel\MinimalTestKernel;
use Yiggle\Hive\Tests\Support\Shared\RecordingLogger;
use Yiggle\Hive\Tests\Support\Translation\StrictTranslator;

abstract class FunctionalTestCase extends WebTestCase
{
    protected EntityManagerInterface $em;

    protected KernelBrowser $client;

    /**
     * @var list<string>
     */
    private array $expectedErrors = [];

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        parent::setUp();
        RecordingLogger::forget();
        StrictTranslator::forget();

        $this->client = static::createClient();

        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $this->em = $em;

        $this->createSchema();
    }

    #[\Override]
    protected function assertPostConditions(): void
    {
        self::assertSame([], StrictTranslator::missing(), 'Translations missing; add them to translations/*.en.yaml and *.nl.yaml.');
        $logged = RecordingLogger::errors();
        self::assertCount(\count($this->expectedErrors), $logged, 'Logged errors: ' . implode(' | ', $logged));
        foreach ($this->expectedErrors as $i => $pattern) {
            self::assertMatchesRegularExpression($pattern, $logged[$i]);
        }
    }

    protected function tearDown(): void
    {
        // A test skipped in setUp() never reaches the entity manager.
        if (isset($this->em)) {
            $this->em->close();
        }
        parent::tearDown();
        static::ensureKernelShutdown();

        while (true) {
            $handler = set_exception_handler(null);
            restore_exception_handler();
            if ($handler === null) {
                break;
            }
            restore_exception_handler();
        }
    }

    /**
     * The test fails unless exactly these errors are logged, in this order; without this call, any logged error fails it.
     */
    protected function expectLoggedErrors(string ...$patterns): void
    {
        $this->expectedErrors = array_values($patterns);
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return MinimalTestKernel::class;
    }

    protected function createSchema(): void
    {
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool = new SchemaTool($this->em);
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }
}
