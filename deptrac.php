<?php

declare(strict_types=1);

/*
 * Dependency rules of ADR 013 §3, checked by `composer deptrac`.
 *
 * Every class is in one context layer named `<Context><Layer>`. Code that has not moved into a context yet sits in
 * the `Legacy*` layers (core) and `LegacyCommerce*` layers, mapped by its technical layer; it follows the layer
 * rules of ADR 001 and the core/commerce split of ADR 012. `deptrac.baseline.yaml` holds today's violations and must
 * be empty before 0.7.0 is tagged.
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
    $ns = 'Yiggle\FormWizardBundle\\';

    /** Same-context layer rules: layer => layers it may use. */
    $layerRules = [
        'Domain' => ['Domain'],
        'Application' => ['Domain', 'Application'],
        'Infrastructure' => ['Domain', 'Application', 'Infrastructure'],
        'UserInterface' => ['Domain', 'Application', 'UserInterface'],
    ];
    /** Layers another context may use. */
    $publicLayers = ['Domain', 'Application'];

    $core = ['Shared', 'Form', 'Submission', 'Upload', 'Mail', 'Webhook', 'Processing'];
    $legacy = ['Legacy', 'LegacyCommerce'];

    /** Context => contexts it may use besides itself. Between legacy and new code only the layer rules apply. */
    $contextRules = [
        'Shared' => [],
        'Form' => ['Shared', 'Legacy'],
        'Submission' => ['Form', 'Shared', 'Legacy'],
        'Upload' => ['Form', 'Shared', 'Legacy'],
        'Mail' => ['Submission', 'Form', 'Upload', 'Shared', 'Legacy'],
        'Webhook' => ['Submission', 'Form', 'Upload', 'Shared', 'Legacy'],
        // Reads every context, including the open payments of Commerce.
        'Processing' => [...$core, 'Commerce', ...$legacy],
        'Commerce' => [...$core, ...$legacy],
        'Legacy' => $core,
        'LegacyCommerce' => [...$core, 'Commerce', 'Legacy'],
    ];

    // Commerce code that has not moved to the Commerce context yet (ADR 012).
    $legacyCommerce = $ns . '(?:'
        . '(?:Application|Domain|Infrastructure|Presentation|Message)\(?:[A-Za-z0-9_]+\)*Commerce\\'
        . '|Domain\Entity\(?:DiscountCode|SubmissionPayment)$'
        . '|Domain\Payment\\'
        . '|Domain\Model\(?:Discount|Vat)\\'
        . '|Domain\Model\Form\PaymentSettings$'
        . '|Domain\Contract\Payment\\'
        . ')';
    $legacyNamespaces = [
        'Domain' => 'Domain\\',
        'Application' => '(?:Application|Message)\\',
        'Infrastructure' => 'Infrastructure\\',
        'UserInterface' => 'Presentation\\',
    ];

    $layers = [];
    foreach ([...$core, 'Commerce'] as $context) {
        foreach (array_keys($layerRules) as $layer) {
            $layers[$context][$layer] = Layer::withName($context . $layer)
                ->collectors($regex($ns . $context . '\\' . $layer . '\\'));
        }
    }
    foreach ($legacyNamespaces as $layer => $namespace) {
        $layers['Legacy'][$layer] = Layer::withName('Legacy' . $layer)->collectors(
            BoolConfig::create(must: [$regex($ns . $namespace)], mustNot: [$regex($legacyCommerce)]),
        );
        $layers['LegacyCommerce'][$layer] = Layer::withName('LegacyCommerce' . $layer)->collectors(
            BoolConfig::create(must: [$regex($ns . $namespace), $regex($legacyCommerce)]),
        );
    }

    // The bundle class only wires and may use everything.
    $bundle = Layer::withName('Bundle')->collectors($regex($ns . 'YiggleFormWizardBundle$'));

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
                $layerRulesOnly = \in_array($context, $legacy, true) || \in_array($other, $legacy, true);
                foreach ($layerRules[$layer] as $target) {
                    if ($layerRulesOnly || \in_array($target, $publicLayers, true)) {
                        $accesses[] = $layers[$other][$target];
                    }
                }
            }
            $rulesets[] = Ruleset::forLayer($definition)->accesses(...$accesses);
        }
    }

    $contextLayers = array_merge(...array_map(array_values(...), array_values($layers)));
    $rulesets[] = Ruleset::forLayer($bundle)->accesses(...$contextLayers, ...$vendorLayers);

    $config
        ->paths('./src')
        ->cacheFile('./var/.deptrac.cache')
        ->baseline('./deptrac.baseline.yaml')
        ->layers(...$contextLayers, ...[$bundle, ...$vendorLayers])
        ->rulesets(...$rulesets);
};
