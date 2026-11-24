<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Commerce\Infrastructure\Maker;

use Symfony\Bundle\MakerBundle\ConsoleStyle;
use Symfony\Bundle\MakerBundle\DependencyBuilder;
use Symfony\Bundle\MakerBundle\Generator;
use Symfony\Bundle\MakerBundle\InputConfiguration;
use Symfony\Bundle\MakerBundle\Maker\AbstractMaker;
use Symfony\Bundle\MakerBundle\Str;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;

/**
 * @internal Registered only when symfony/maker-bundle is installed.
 */
final class MakeWizardPaymentProvider extends AbstractMaker
{
    #[\Override]
    public static function getCommandName(): string
    {
        return 'make:wizard-payment-provider';
    }

    public static function getCommandDescription(): string
    {
        return 'Create a form wizard payment provider skeleton.';
    }

    #[\Override]
    public function configureCommand(Command $command, InputConfiguration $inputConfig): void
    {
        $command->addArgument('name', InputArgument::OPTIONAL, 'Name of the payment provider (e.g. <fg=yellow>Stripe</>)');
    }

    #[\Override]
    public function configureDependencies(DependencyBuilder $dependencies): void
    {
    }

    #[\Override]
    public function generate(InputInterface $input, ConsoleStyle $io, Generator $generator): void
    {
        $provider = $generator->createClassNameDetails((string) $input->getArgument('name'), 'FormWizard\\Payment\\', 'PaymentProvider');
        $alias = Str::asSnakeCase(Str::removeSuffix($provider->getShortName(), 'PaymentProvider'));

        $generator->generateClass($provider->getFullName(), __DIR__ . '/../../../../config/skeleton/PaymentProvider.tpl.php', [
            'alias' => $alias,
        ]);
        $generator->writeChanges();

        $this->writeSuccessMessage($io);
        $io->text([
            'Next: create the payment in <info>startPayment()</info> and map the provider status in <info>fetchStatus()</info>.',
            \sprintf('Webhooks are received on the route <info>fw_wizard_payment_webhook</info> with provider "%s".', $alias),
        ]);
    }
}
