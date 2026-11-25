<?php

declare(strict_types=1);

/*
 * Dependency rules of ADR 013 §3, checked by `composer deptrac`.
 *
 * Every class is in one context layer named `<Context><Layer>`; `src/Message` only holds the v0.4.2 class_alias of
 * `ProcessSubmission` and declares no class. `deptrac.baseline.yaml` must stay empty.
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

    /** Context => contexts it may use besides itself. */
    $contextRules = [
        'Shared' => [],
        'Form' => ['Shared'],
        'Submission' => ['Form', 'Upload', 'Shared'],
        'Upload' => ['Form', 'Shared'],
        'Mail' => ['Submission', 'Form', 'Upload', 'Shared'],
        'Webhook' => ['Submission', 'Form', 'Upload', 'Shared'],
        // Reads every core context; Commerce adds its signals through tagged providers.
        'Processing' => $core,
        'Commerce' => $core,
    ];

    /**
     * Context => [layer => [other context, its non-public layer]] allowed on top of the rules above (ADR 013 §3):
     * Commerce extends the website wizard, so its UI builds on Submission's form types and flow services.
     */
    $extraAccesses = [
        'Commerce' => [
            'UserInterface' => [['Submission', 'UserInterface']],
        ],
    ];

    $layers = [];
    foreach ([...$core, 'Commerce'] as $context) {
        foreach (array_keys($layerRules) as $layer) {
            $layers[$context][$layer] = Layer::withName($context . $layer)
                ->collectors($regex($ns . $context . '\\' . $layer . '\\'));
        }
    }

    // The bundle class is the composition root: it only wires and may use everything, including Commerce.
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
