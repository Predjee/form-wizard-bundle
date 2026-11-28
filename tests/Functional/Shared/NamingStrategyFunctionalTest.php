<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Functional\Shared;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\SchemaValidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Yiggle\FormWizardBundle\Tests\Kernel\IsolatedKernel;
use Yiggle\FormWizardBundle\Tests\Kernel\MinimalTestKernel;
use Yiggle\FormWizardBundle\Tests\Kernel\UnderscoreNamingTestKernel;

/**
 * Every bundle column carries an explicit name, so the host's Doctrine naming strategy cannot change the schema (FW-801).
 */
final class NamingStrategyFunctionalTest extends TestCase
{
    public function testTheSchemaIsTheSameOnTheDefaultAndTheUnderscoreNamingStrategy(): void
    {
        $default = $this->createSchemaSql(new MinimalTestKernel('test', false));
        $underscore = $this->createSchemaSql(new UnderscoreNamingTestKernel('test', false));

        self::assertNotEmpty($default);
        self::assertSame($underscore, $default);
    }

    /**
     * @return list<string>
     */
    private function createSchemaSql(KernelInterface $kernel): array
    {
        return IsolatedKernel::run($kernel, static function (KernelInterface $kernel): array {
            $em = $kernel->getContainer()->get('doctrine.orm.entity_manager');
            self::assertInstanceOf(EntityManagerInterface::class, $em);
            self::assertSame([], new SchemaValidator($em)->validateMapping());

            return new SchemaTool($em)->getCreateSchemaSql($em->getMetadataFactory()->getAllMetadata());
        });
    }
}
