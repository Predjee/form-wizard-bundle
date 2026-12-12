<?php

declare(strict_types=1);

/*
 * Dependency rules of ADR 007, checked by `composer deptrac`.
 *
 * Every class is in one context layer named `<Context><Layer>`. `deptrac.baseline.yaml` must stay empty.
 */

use Deptrac\Deptrac\Contract\Config\Collector\BoolConfig;
use Deptrac\Deptrac\Contract\Config\Collector\ClassNameRegexConfig;
use Deptrac\Deptrac\Contract\Config\DeptracConfig;
use Deptrac\Deptrac\Contract\Config\Layer;
use Deptrac\Deptrac\Contract\Config\Ruleset;

return static function (DeptracConfig $config): void {
    // Patterns are written with plain namespace separators. Deptrac's config API escapes backslashes again, so they
    // are matched as "a character that cannot appear in a name" instead.
    $regex = static fn (string $pattern): ClassNameRegexConfig => ClassNameRegexConfig::create(
        '#^' . str_replace('\\', '[^A-Za-z0-9_]', $pattern) . '#',
    );
    $ns = 'Yiggle\Hive\\';

    /** Same-context layer rules: layer => layers it may use. */
    $layerRules = [
        'Domain' => ['Domain'],
        'Application' => ['Domain', 'Application'],
        'Infrastructure' => ['Domain', 'Application', 'Infrastructure'],
        'UserInterface' => ['Domain', 'Application', 'UserInterface'],
    ];
    /** Layers another context may use. */
    $publicLayers = ['Domain', 'Application'];

    $core = ['Shared', 'Form', 'Submission', 'Upload', 'Notification', 'Processing'];
    $money = ['Pricing', 'Discount', 'Tax', 'Payment', 'Ordering'];

    /**
     * Context => contexts it may use besides itself. No core context lists a money context: the core never uses money.
     * Money contexts use the core and, where listed, each other; the cycles among them are known debt.
     */
    $contextRules = [
        'Shared' => [],
        'Form' => ['Shared'],
        'Submission' => ['Form', 'Upload', 'Shared'],
        'Upload' => ['Form', 'Shared'],
        'Notification' => ['Submission', 'Form', 'Upload', 'Shared'],
        // Reads every core context; money contexts add their signals through tagged providers.
        'Processing' => ['Shared', 'Form', 'Submission', 'Upload', 'Notification'],
        'Pricing' => [...$core, 'Discount', 'Tax', 'Payment', 'Ordering'],
        'Discount' => [...$core, 'Payment'],
        'Tax' => [...$core, 'Payment', 'Ordering'],
        'Payment' => [...$core, 'Discount', 'Tax', 'Ordering'],
        'Ordering' => [...$core, 'Tax', 'Payment'],
    ];

    /**
     * Context => [layer => [other context, its non-public layer]] allowed on top of the rules above. Money contexts
     * extend the website wizard, so their UI builds on Submission's form types and flow services; their admin
     * settings sections share the payment tab's visibility conditions.
     */
    $extraAccesses = [
        'Pricing' => [
            'UserInterface' => [['Submission', 'UserInterface'], ['Discount', 'UserInterface']],
        ],
        'Discount' => [
            'Infrastructure' => [['Payment', 'Infrastructure']],
            'UserInterface' => [['Submission', 'UserInterface']],
        ],
        'Tax' => [
            'Infrastructure' => [['Payment', 'Infrastructure']],
            'UserInterface' => [['Submission', 'UserInterface']],
        ],
        'Payment' => [
            'UserInterface' => [['Submission', 'UserInterface']],
        ],
        'Ordering' => [
            'Infrastructure' => [['Payment', 'Infrastructure'], ['Tax', 'Infrastructure']],
            'UserInterface' => [['Submission', 'UserInterface']],
        ],
    ];

    $layers = [];
    foreach ([...$core, ...$money] as $context) {
        foreach (array_keys($layerRules) as $layer) {
            $layers[$context][$layer] = Layer::withName($context . $layer)
                ->collectors($regex($ns . $context . '\\' . $layer . '\\'));
        }
    }

    // The EU VAT regime and its adapters (VIES) sit in Tax, but nothing outside them reaches in: EU rules stay out of
    // the neutral core and every other regime.
    $euVatPattern = $ns . 'Tax\Application\Regime\EuVat\\';
    $euVatInfrastructurePattern = $ns . 'Tax\Infrastructure\EuVat\\';
    $layers['Tax']['Application'] = Layer::withName('TaxApplication')->collectors(
        BoolConfig::create(must: [$regex($ns . 'Tax\Application\\')], mustNot: [$regex($euVatPattern)]),
    );
    $layers['Tax']['Infrastructure'] = Layer::withName('TaxInfrastructure')->collectors(
        BoolConfig::create(must: [$regex($ns . 'Tax\Infrastructure\\')], mustNot: [$regex($euVatInfrastructurePattern)]),
    );
    $euVat = Layer::withName('TaxEuVat')->collectors($regex($euVatPattern));
    $euVatInfrastructure = Layer::withName('TaxEuVatInfrastructure')->collectors($regex($euVatInfrastructurePattern));

    // The bundle class is the composition root: it only wires and may use everything, including the money contexts.
    $bundle = Layer::withName('Bundle')->collectors($regex($ns . 'YiggleHiveBundle$'));

    // Vendor code the Domain may use; framework code the Application may not use; everything else.
    $domainVendorPattern = '(?:Doctrine\ORM\Mapping\|Doctrine\DBAL\Types\|Doctrine\Common\Collections\\'
        . '|Symfony\Component\Uid\|Symfony\Component\Validator\\)';
    $frameworkPattern = '(?:Doctrine\|Sulu\|Twig\|Symfony\Bridge\Twig\|Symfony\Component\Http(?:Foundation|Kernel)\\)';
    $domainVendor = Layer::withName('VendorDomain')->collectors($regex($domainVendorPattern));
    $framework = Layer::withName('VendorFramework')->collectors(
        BoolConfig::create(must: [$regex($frameworkPattern)], mustNot: [$regex($domainVendorPattern)]),
    );
    $vendor = Layer::withName('Vendor')->collectors(BoolConfig::create(
        must: [$regex('[A-Za-z_][A-Za-z0-9_]*\\')],
        mustNot: [$regex('Yiggle\\'), $regex($domainVendorPattern), $regex($frameworkPattern)],
    ));
    $vendorLayers = [$domainVendor, $framework, $vendor];
    $vendorRules = [
        'Domain' => [$domainVendor],
        'Application' => [$domainVendor, $vendor],
        'Infrastructure' => $vendorLayers,
        'UserInterface' => $vendorLayers,
    ];

    $rulesets = [];
    foreach ($layers as $context => $contextLayers) {
        foreach ($contextLayers as $layer => $definition) {
            $accesses = $vendorRules[$layer];
            foreach ($layerRules[$layer] as $target) {
                if ($target !== $layer) {
                    $accesses[] = $contextLayers[$target];
                }
            }
            foreach ($contextRules[$context] as $other) {
                foreach ($layerRules[$layer] as $target) {
                    if (\in_array($target, $publicLayers, true)) {
                        $accesses[] = $layers[$other][$target];
                    }
                }
            }
            foreach ($extraAccesses[$context][$layer] ?? [] as [$other, $target]) {
                $accesses[] = $layers[$other][$target];
            }
            $rulesets[] = Ruleset::forLayer($definition)->accesses(...$accesses);
            if ($context === 'Tax' && $layer === 'Application') {
                $rulesets[] = Ruleset::forLayer($euVat)->accesses($definition, ...$accesses);
            }
            if ($context === 'Tax' && $layer === 'Infrastructure') {
                $rulesets[] = Ruleset::forLayer($euVatInfrastructure)->accesses($definition, $euVat, ...$accesses);
            }
        }
    }

    $contextLayers = array_merge(...array_map(array_values(...), array_values($layers)));
    $rulesets[] = Ruleset::forLayer($bundle)->accesses(...[...$contextLayers, $euVat, $euVatInfrastructure, ...$vendorLayers]);

    $config
        ->paths('./src')
        ->cacheFile('./var/.deptrac.cache')
        ->baseline('./deptrac.baseline.yaml')
        ->layers(...$contextLayers, ...[$euVat, $euVatInfrastructure, $bundle, ...$vendorLayers])
        ->rulesets(...$rulesets);
};
