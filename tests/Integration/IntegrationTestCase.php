<?php

declare(strict_types=1);

namespace Yiggle\Hive\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Yiggle\Hive\Tests\Kernel\MinimalTestKernel;
use Yiggle\Hive\Tests\Support\Translation\StrictTranslator;

abstract class IntegrationTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        StrictTranslator::forget();

        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        assert($em instanceof EntityManagerInterface);
        $this->em = $em;

        $tool = new SchemaTool($this->em);
        $meta = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($meta);
        $tool->createSchema($meta);
    }

    #[\Override]
    protected function assertPostConditions(): void
    {
        self::assertSame([], StrictTranslator::missing(), 'Translations missing; add them to translations/*.en.yaml and *.nl.yaml.');
    }

    protected function tearDown(): void
    {
        $this->em->close();
        parent::tearDown();
        restore_exception_handler();
    }

    #[\Override]
    protected static function getKernelClass(): string
    {
        return MinimalTestKernel::class;
    }
}
