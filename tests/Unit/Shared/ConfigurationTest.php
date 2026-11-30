<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Shared;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ArrayNode;
use Symfony\Component\Config\Definition\BaseNode;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\NodeInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\Definition\PrototypedArrayNode;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Yiggle\FormWizardBundle\YiggleFormWizardBundle;

/**
 * The configuration tree is the first documentation a host reads (config:dump-reference, config/reference.php).
 */
final class ConfigurationTest extends TestCase
{
    public function testEveryOptionIsDocumented(): void
    {
        $undocumented = [];
        $this->collectUndocumented($this->tree(), $undocumented);

        self::assertSame([], $undocumented, 'Add an info() to these options in config/definition.php.');
    }

    public function testTheVisualBuilderIsTheDefaultFormEditor(): void
    {
        self::assertSame('builder', $this->process([])['admin']['form_editor']);
    }

    #[IgnoreDeprecations]
    public function testTheDeprecatedBlockEditorCanStillBeChosen(): void
    {
        $this->expectUserDeprecationMessageMatches('/"blocks" value of "yiggle_form_wizard\.admin\.form_editor" is deprecated/');

        self::assertSame('blocks', $this->process([
            'admin' => [
                'form_editor' => 'blocks',
            ],
        ])['admin']['form_editor']);
    }

    public function testValidThemeTokensAreAccepted(): void
    {
        $config = $this->process([
            'mail' => [
                'theme' => [
                    'text' => '#111827',
                    'font_family' => 'Inter, Arial, sans-serif',
                    'radius_md' => 8,
                ],
            ],
        ]);

        self::assertSame(8, $config['mail']['theme']['radius_md']);
    }

    /**
     * @param array<string, mixed> $theme
     */
    #[DataProvider('invalidThemes')]
    public function testInvalidThemeTokenNamesTheProblem(array $theme, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('yiggle_form_wizard.mail.theme');
        $this->expectExceptionMessage($message);

        $this->process([
            'mail' => [
                'theme' => $theme,
            ],
        ]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidThemes(): iterable
    {
        yield 'unknown token' => [[
            'primary' => '#000000',
        ], 'unknown token "primary"; allowed: text, body'];
        yield 'color' => [[
            'text' => 'red',
        ], '"text" must be a hex color'];
        yield 'radius' => [[
            'radius_lg' => 64,
        ], '"radius_lg" must be a whole number of pixels between 0 and 40'];
        yield 'font' => [[
            'font_family' => 'Arial; color: red',
        ], '"font_family" must be a plain font list'];
    }

    /**
     * @param list<string> $undocumented
     */
    private function collectUndocumented(NodeInterface $node, array &$undocumented): void
    {
        if ($node instanceof BaseNode && $node->getInfo() === null && ! $this->isGroup($node)) {
            $undocumented[] = $node->getPath();
        }

        if ($node instanceof PrototypedArrayNode) {
            return;
        }

        if ($node instanceof ArrayNode) {
            foreach ($node->getChildren() as $child) {
                $this->collectUndocumented($child, $undocumented);
            }
        }
    }

    /**
     * Groups whose children explain them (notifiers.email, payment.mollie) need no info of their own.
     */
    private function isGroup(BaseNode $node): bool
    {
        return $node instanceof ArrayNode && ! $node instanceof PrototypedArrayNode && $node->getChildren() !== [];
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function process(array $config): array
    {
        return new Processor()->process($this->tree(), [$config]);
    }

    private function tree(): NodeInterface
    {
        $builder = new ContainerBuilder();
        $builder->setParameter('kernel.project_dir', sys_get_temp_dir());
        $extension = new YiggleFormWizardBundle()->getContainerExtension();
        self::assertInstanceOf(ConfigurationExtensionInterface::class, $extension);
        $configuration = $extension->getConfiguration([], $builder);
        self::assertNotNull($configuration);

        return $configuration->getConfigTreeBuilder()->buildTree();
    }
}
