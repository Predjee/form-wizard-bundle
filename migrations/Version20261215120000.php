<?php

declare(strict_types=1);

namespace Yiggle\Hive\Migrations;

use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\TableEditor;
use Doctrine\Migrations\AbstractMigration;
use Yiggle\Hive\Shared\Infrastructure\Doctrine\Migration\MigrationSchema;

/**
 * FW-997c: the rename to Yiggle Hive (ADR 023). Every `fw_*` table becomes `hive_*` with its indexes and foreign keys,
 * and the Sulu rows that name the bundle follow: role grants, per-form permissions, activities, trash items and page
 * references.
 *
 * Guarded by the `hive_forms` table, so running it again is skipped.
 */
final class Version20261215120000 extends AbstractMigration
{
    /**
     * @var array<non-empty-string, non-empty-string>
     */
    private const array TABLES = [
        'fw_forms' => 'hive_forms',
        'fw_steps' => 'hive_steps',
        'fw_fields' => 'hive_fields',
        'fw_step_fields' => 'hive_step_fields',
        'fw_submission' => 'hive_submission',
        'fw_submission_payment' => 'hive_submission_payment',
        'fw_sent_notifications' => 'hive_sent_notifications',
        'fw_webhook_attempts' => 'hive_webhook_attempts',
        'fw_reservations' => 'hive_reservations',
        'fw_form_payment_settings' => 'hive_form_payment_settings',
        'fw_discount_code_series' => 'hive_discount_code_series',
        'fw_discount_codes' => 'hive_discount_codes',
        'fw_shop_settings' => 'hive_shop_settings',
        'fw_tax_rates' => 'hive_tax_rates',
        'fw_orders' => 'hive_orders',
        'fw_order_lines' => 'hive_order_lines',
        'fw_refunds' => 'hive_refunds',
        'fw_invoice_sequences' => 'hive_invoice_sequences',
        'fw_invoices' => 'hive_invoices',
    ];

    /**
     * @var array<non-empty-string, non-empty-string>
     */
    private const array SECURITY_CONTEXTS = [
        'yiggle.dynamic_form_wizard' => 'yiggle.hive.forms',
        'yiggle.dynamic_form_wizard_submissions' => 'yiggle.hive.submissions',
        'yiggle.dynamic_form_wizard_submissions_export' => 'yiggle.hive.submissions_export',
        'yiggle.dynamic_form_wizard_integrations' => 'yiggle.hive.integrations',
        'yiggle.dynamic_form_wizard_payment' => 'yiggle.hive.payment',
        'yiggle.dynamic_form_wizard_processing' => 'yiggle.hive.processing',
    ];

    /**
     * @var array<non-empty-string, non-empty-string>
     */
    private const array RESOURCE_KEYS = [
        'fw_forms' => 'hive_forms',
        'fw_submissions' => 'hive_submissions',
        'fw_discount_codes' => 'hive_discount_codes',
        'fw_discount_code_series' => 'hive_discount_code_series',
        'fw_shop_settings' => 'hive_shop_settings',
        'fw_invoices' => 'hive_invoices',
        'fw_failed_messages' => 'hive_failed_messages',
        'fw_unconfirmed_submissions' => 'hive_unconfirmed_submissions',
    ];

    /**
     * Per-form permissions name the form class; the namespace changed with FW-997a. A host's own form class keeps its
     * name, so only the bundle's default class moves.
     *
     * @var array<non-empty-string, non-empty-string>
     */
    private const array FORM_CLASSES = [
        'Yiggle\FormWizardBundle\Form\Domain\Model\WizardForm' => \Yiggle\Hive\Form\Domain\Model\WizardForm::class,
    ];

    /**
     * Doctrine names generated keys after the table, so `IDX_`, `UNIQ_` and `FK_` names carry its hash.
     */
    private const array GENERATED_KEY_PREFIXES = ['IDX_', 'UNIQ_', 'FK_'];

    #[\Override]
    public function getDescription(): string
    {
        return 'Yiggle Hive: fw_* tables, security contexts and admin resource keys renamed to hive_*';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->skipIf($schema->hasTable('hive_forms'), 'The tables are already renamed to hive_*.');
        $this->abortIf(! $schema->hasTable('fw_forms'), 'fw_forms does not exist: earlier migrations have not run.');

        $this->rename($schema, self::TABLES);
        $this->moveSuluRows(self::SECURITY_CONTEXTS, self::RESOURCE_KEYS, self::FORM_CLASSES);
    }

    #[\Override]
    public function down(Schema $schema): void
    {
        $this->skipIf(! $schema->hasTable('hive_forms'), 'The tables are not renamed to hive_*.');

        $this->rename($schema, array_flip(self::TABLES));
        $this->moveSuluRows(array_flip(self::SECURITY_CONTEXTS), array_flip(self::RESOURCE_KEYS), array_flip(self::FORM_CLASSES));
    }

    /**
     * Renames the tables, then their keys in two steps: drop the foreign keys and rename the indexes, then add the
     * foreign keys under their new names. Doctrine matches foreign keys by definition, not name, so one diff would not
     * rename them.
     *
     * @param array<non-empty-string, non-empty-string> $tables old name => new name
     */
    private function rename(Schema $schema, array $tables): void
    {
        $tables = array_filter($tables, $schema->hasTable(...), \ARRAY_FILTER_USE_KEY);
        foreach ($tables as $old => $new) {
            $this->addSql($this->platform->getRenameTableSQL($old, $new));
        }

        $editor = $schema->edit();
        foreach ($tables as $old => $new) {
            $editor->renameTableByUnquotedName($old, $new);
        }
        $renamed = $editor->create();

        $withoutForeignKeys = $renamed->edit();
        $renamedKeys = $renamed->edit();
        foreach ($tables as $old => $new) {
            $table = $renamed->getTable($new);
            $indexes = [];
            foreach ($table->getIndexes() as $index) {
                $name = $index->getObjectName()->getIdentifier()->getValue();
                $newName = self::keyName($name, $old, $new);
                if ($newName !== $name) {
                    $indexes[$name] = $newName;
                }
            }
            $foreignKeys = [];
            foreach ($table->getForeignKeys() as $foreignKey) {
                $name = $foreignKey->getObjectName()?->getIdentifier()->getValue();
                $referenced = $foreignKey->getReferencedTableName()->getUnqualifiedName()->getValue();
                if ($name === null || (self::keyName($name, $old, $new) === $name && ! isset($tables[$referenced]))) {
                    continue;
                }
                $foreignKeys[$name] = self::renamedForeignKey($foreignKey, self::keyName($name, $old, $new), $tables[$referenced] ?? $referenced);
            }

            $renameIndexes = static function (TableEditor $editor) use ($indexes, $foreignKeys): void {
                foreach ($indexes as $name => $newName) {
                    $editor->renameIndexByUnquotedName($name, $newName);
                }
                foreach (array_keys($foreignKeys) as $name) {
                    $editor->dropForeignKeyConstraintByUnquotedName($name);
                }
            };
            $withoutForeignKeys->modifyTableByUnquotedName($new, $renameIndexes);
            $renamedKeys->modifyTableByUnquotedName($new, static function (TableEditor $editor) use ($renameIndexes, $foreignKeys): void {
                $renameIndexes($editor);
                foreach ($foreignKeys as $foreignKey) {
                    $editor->addForeignKeyConstraint($foreignKey);
                }
            });
        }

        $schemaManager = $this->connection->createSchemaManager();
        $middle = $withoutForeignKeys->create();
        foreach ([
            ...MigrationSchema::diffSql($schemaManager, $this->platform, $renamed, $middle),
            ...MigrationSchema::diffSql($schemaManager, $this->platform, $middle, $renamedKeys->create()),
        ] as $sql) {
            $this->addSql($sql);
        }
    }

    /**
     * @param array<non-empty-string, non-empty-string> $contexts
     * @param array<non-empty-string, non-empty-string> $resourceKeys
     * @param array<non-empty-string, non-empty-string> $formClasses
     */
    private function moveSuluRows(array $contexts, array $resourceKeys, array $formClasses): void
    {
        $schemaManager = $this->connection->createSchemaManager();
        $has = static fn (string $table): bool => $schemaManager->tablesExist([$table]);

        foreach ($contexts as $old => $new) {
            if ($has('se_permissions')) {
                $this->addSql('UPDATE se_permissions SET context = ? WHERE context = ?', [$new, $old]);
            }
            if ($has('ac_activities')) {
                $this->addSql('UPDATE ac_activities SET resourceSecurityContext = ? WHERE resourceSecurityContext = ?', [$new, $old]);
            }
            if ($has('tr_trash_items')) {
                $this->addSql('UPDATE tr_trash_items SET resourceSecurityContext = ? WHERE resourceSecurityContext = ?', [$new, $old]);
            }
        }
        foreach ($resourceKeys as $old => $new) {
            if ($has('ac_activities')) {
                $this->addSql('UPDATE ac_activities SET resourceKey = ? WHERE resourceKey = ?', [$new, $old]);
            }
            if ($has('tr_trash_items')) {
                $this->addSql('UPDATE tr_trash_items SET resourceKey = ? WHERE resourceKey = ?', [$new, $old]);
            }
            if ($has('re_references')) {
                $this->addSql('UPDATE re_references SET resourceKey = ? WHERE resourceKey = ?', [$new, $old]);
            }
        }
        foreach ($formClasses as $old => $new) {
            if ($has('se_access_controls')) {
                $this->addSql('UPDATE se_access_controls SET entityClass = ? WHERE entityClass = ?', [$new, $old]);
            }
        }
    }

    /**
     * The key's name on the renamed table: a generated name gets the hash of the new table, a bundle name its new
     * prefix, anything else (a host's own key) stays.
     *
     * @param non-empty-string $name
     *
     * @return non-empty-string
     */
    private static function keyName(string $name, string $oldTable, string $newTable): string
    {
        $oldHash = strtoupper(dechex(crc32($oldTable)));
        foreach (self::GENERATED_KEY_PREFIXES as $prefix) {
            if (str_starts_with(strtoupper($name), $prefix . $oldHash)) {
                return $prefix . strtoupper(dechex(crc32($newTable))) . substr($name, \strlen($prefix . $oldHash));
            }
        }

        [$oldPrefix, $newPrefix] = str_starts_with($oldTable, 'fw_') ? ['fw_', 'hive_'] : ['hive_', 'fw_'];
        if (str_starts_with($name, $oldPrefix)) {
            return $newPrefix . substr($name, \strlen($oldPrefix));
        }
        if (str_starts_with($name, 'IDX_' . strtoupper($oldPrefix))) {
            return 'IDX_' . strtoupper($newPrefix) . substr($name, \strlen('IDX_' . $oldPrefix));
        }

        return $name;
    }

    /**
     * @param non-empty-string $name
     * @param non-empty-string $referencedTable
     */
    private static function renamedForeignKey(ForeignKeyConstraint $foreignKey, string $name, string $referencedTable): ForeignKeyConstraint
    {
        return $foreignKey->edit()
            ->setUnquotedName($name)
            ->setUnquotedReferencedTableName($referencedTable)
            ->create();
    }
}
