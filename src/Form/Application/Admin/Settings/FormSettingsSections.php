<?php

declare(strict_types=1);

namespace Yiggle\Hive\Form\Application\Admin\Settings;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Yiggle\Hive\Form\Application\Admin\FormAdminPermissions;
use Yiggle\Hive\Form\Application\Publishing\PublishBlockerInterface;
use Yiggle\Hive\Form\Application\Validation\InvalidWizardDefinition;
use Yiggle\Hive\Form\Domain\Model\WizardFormInterface;

/**
 * Reads and writes the values of every available settings section through the form resource, within the current
 * user's permissions on secured sections.
 *
 * @internal
 */
final readonly class FormSettingsSections
{
    /**
     * Payload key listing what the current user may not change; the admin disables those fields.
     */
    public const string READ_ONLY_KEY = '_readOnly';

    /**
     * Payload key listing the sections the current user may not see; the admin leaves them out.
     */
    public const string HIDDEN_KEY = '_hidden';

    /**
     * Entry in the read-only list for the steps builder, next to section keys.
     */
    public const string STEPS = 'steps';

    /**
     * Payload key holding the summary of every section the current user may see, keyed by section key.
     */
    public const string SUMMARIES_KEY = '_summaries';

    /**
     * Prefix of the payload keys of the section toggle of ADR 017; still stripped from the payload, never stored.
     *
     * @deprecated since 0.6, no screen sends these keys any more (ADR 024); removed in 2.0.
     */
    public const string TOGGLE_PREFIX = '_open_';

    /**
     * @param iterable<FormSettingsSectionInterface> $sections
     * @param iterable<PublishBlockerInterface> $publishBlockers
     */
    public function __construct(
        private FormSettingsAccessInterface $access,
        #[AutowireIterator(FormSettingsSectionInterface::TAG)]
        private iterable $sections = [],
        #[AutowireIterator(PublishBlockerInterface::TAG)]
        private iterable $publishBlockers = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function read(WizardFormInterface $form): array
    {
        $values = [];
        foreach ($this->available() as $section) {
            if ($this->canView($section)) {
                $values = [...$values, ...$section->read($form)];
            }
        }

        return $values;
    }

    /**
     * Keys of the sections, and the steps builder, the current user may see but not change.
     *
     * @return list<string>
     */
    public function readOnly(): array
    {
        $formEditable = $this->access->canEdit(FormAdminPermissions::SECURITY_CONTEXT);
        $keys = $formEditable ? [] : [self::STEPS];
        foreach ($this->available() as $section) {
            if (! $formEditable || ! $this->canEdit($section)) {
                $keys[] = $section::key();
            }
        }

        return $keys;
    }

    /**
     * Keys of the sections the current user may not see. Sulu caches the metadata for every user, so the admin
     * hides them by this list instead.
     *
     * @return list<string>
     */
    public function hidden(): array
    {
        $keys = [];
        foreach ($this->available() as $section) {
            if (! $this->canView($section)) {
                $keys[] = $section::key();
            }
        }

        return $keys;
    }

    /**
     * Checks every section before writing any, so a refused save leaves the form untouched.
     *
     * @param array<string, mixed> $payload
     *
     * @throws SettingsAccessDenied
     */
    public function write(WizardFormInterface $form, array $payload): void
    {
        $payload = array_filter(
            $payload,
            static fn (string|int $key): bool => ! str_starts_with((string) $key, self::TOGGLE_PREFIX),
            \ARRAY_FILTER_USE_KEY,
        );

        $editable = [];
        foreach ($this->available() as $section) {
            if ($this->canEdit($section)) {
                $editable[] = $section;
            } else {
                $this->assertUnchanged($section, $form, $payload);
            }
        }

        $wasOnline = $form->isPublished();
        $blockedBefore = $wasOnline && $this->publishBlock($form, false) !== null;
        foreach ($editable as $section) {
            $section->write($form, $payload);
        }

        // On the saved state, so settings of several tabs in one save count together. A form that was already
        // blocked keeps its other settings saveable.
        $block = $form->isPublished() && ! $blockedBefore ? $this->publishBlock($form, ! $wasOnline) : null;
        if ($block !== null) {
            throw $block;
        }
    }

    /**
     * Available sections of one tab, in position order. Independent of the user: Sulu caches the metadata built
     * from it.
     *
     * @return list<FormSettingsSectionInterface>
     */
    public function forTab(string $tab): array
    {
        return self::ordered(array_values(array_filter(
            $this->available(),
            static fn (FormSettingsSectionInterface $section): bool => $section->tab() === $tab,
        )));
    }

    /**
     * Tab of an available section, by its key.
     */
    public function tabOf(string $sectionKey): string
    {
        foreach ($this->available() as $section) {
            if ($section::key() === $sectionKey) {
                return $section->tab();
            }
        }

        throw new \InvalidArgumentException(\sprintf('No settings section "%s" is available.', $sectionKey));
    }

    /**
     * The section's name inside its tab: the part of its key after the first dot, unique per tab.
     */
    public static function sectionName(FormSettingsSectionInterface $section): string
    {
        $key = $section::key();
        $dot = strpos($key, '.');

        return $dot === false ? $key : substr($key, $dot + 1);
    }

    /**
     * Payload key of the toggle that opened a collapsed section.
     *
     * @deprecated since 0.6, sections no longer collapse (ADR 024); removed in 2.0.
     */
    public static function toggleName(string $sectionKey): string
    {
        return self::TOGGLE_PREFIX . preg_replace('/[^A-Za-z0-9_]/', '_', $sectionKey);
    }

    /**
     * The state sentences of the sections the current user may see, of one tab or of all, keyed by section key in
     * tab and position order.
     *
     * @return array<string, SettingsSummary>
     */
    public function summaries(WizardFormInterface $form, ?string $tab = null): array
    {
        $sections = $tab === null ? self::ordered($this->available()) : $this->forTab($tab);
        $summaries = [];
        foreach ($sections as $section) {
            if (! $section instanceof FormSettingsSummaryInterface || ! $this->canView($section)) {
                continue;
            }

            $summary = $section->summary($form);
            if ($summary !== null) {
                $summaries[$section::key()] = $summary;
            }
        }

        return $summaries;
    }

    private function publishBlock(WizardFormInterface $form, bool $goingOnline): ?InvalidWizardDefinition
    {
        foreach ($this->publishBlockers as $blocker) {
            $block = $blocker->blocks($form, $goingOnline);
            if ($block !== null) {
                return $block;
            }
        }

        return null;
    }

    /**
     * The admin sends the whole resource back on every save, so values it only read are allowed when they did not
     * change. Nothing of the section is written either way.
     *
     * @param array<string, mixed> $payload
     */
    private function assertUnchanged(FormSettingsSectionInterface $section, WizardFormInterface $form, array $payload): void
    {
        $stored = $this->canView($section) ? $section->read($form) : [];
        foreach ($section::payloadKeys() as $key) {
            if (! \array_key_exists($key, $payload)) {
                continue;
            }
            if (! \array_key_exists($key, $stored) || self::canonical($payload[$key]) !== self::canonical($stored[$key])) {
                throw SettingsAccessDenied::forSection($section::key());
            }
        }
    }

    /**
     * Key order and number forms (`10` or `10.0`) do not survive the browser reliably, so they do not count.
     */
    private static function canonical(mixed $value): string
    {
        return json_encode(self::sortKeys($value), \JSON_THROW_ON_ERROR);
    }

    private static function sortKeys(mixed $value): mixed
    {
        if (! \is_array($value)) {
            return $value;
        }

        $value = array_map(self::sortKeys(...), $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /**
     * @param list<FormSettingsSectionInterface> $sections
     *
     * @return list<FormSettingsSectionInterface>
     */
    private static function ordered(array $sections): array
    {
        usort($sections, static fn (FormSettingsSectionInterface $a, FormSettingsSectionInterface $b): int => [$a->tab(), $a->position(), $a::key()] <=> [$b->tab(), $b->position(), $b::key()]);

        return $sections;
    }

    private function canView(FormSettingsSectionInterface $section): bool
    {
        return ! $section instanceof SecuredFormSettingsSectionInterface
            || $this->access->canView($section->securityContext());
    }

    private function canEdit(FormSettingsSectionInterface $section): bool
    {
        return ! $section instanceof SecuredFormSettingsSectionInterface
            || $this->access->canEdit($section->securityContext());
    }

    /**
     * @return list<FormSettingsSectionInterface>
     */
    private function available(): array
    {
        $available = [];
        foreach ($this->sections as $section) {
            if ($section->isAvailable()) {
                $available[] = $section;
            }
        }

        return $available;
    }
}
