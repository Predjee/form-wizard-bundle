<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * FW-947: carries existing role permissions over to the security contexts of "permissions per task" (ADR 006), so
 * no role loses access. The one bundle migration that writes Sulu's `se_permissions` (ADR 012, point 5).
 *
 * Only adds a row where the role has none for the context yet, so running it twice, or after an administrator
 * already set the new permissions, changes nothing.
 */
final class Version20261202120000 extends AbstractMigration
{
    private const string TABLE = 'se_permissions';

    private const string FORMS = 'yiggle.dynamic_form_wizard';

    private const string SUBMISSIONS = 'yiggle.dynamic_form_wizard_submissions';

    private const int VIEW = 64;

    private const int EDIT = 16;

    /**
     * New context => [existing context, permission bits taken over from it].
     */
    private const array GRANTS = [
        'yiggle.dynamic_form_wizard_integrations' => [self::FORMS, self::VIEW | self::EDIT],
        'yiggle.dynamic_form_wizard_payment' => [self::FORMS, self::VIEW | self::EDIT],
        'yiggle.dynamic_form_wizard_submissions_export' => [self::SUBMISSIONS, self::VIEW],
    ];

    #[\Override]
    public function getDescription(): string
    {
        return 'Form wizard: grant the integrations, payment and export permissions to roles that had them through forms and submissions';
    }

    #[\Override]
    public function up(Schema $schema): void
    {
        $this->skipIf(! $schema->hasTable(self::TABLE), 'se_permissions does not exist: Sulu security is not installed.');

        foreach (self::GRANTS as $context => [$source, $bits]) {
            $this->addSql(
                \sprintf(
                    'INSERT INTO %1$s (context, permissions, idRoles)'
                    . ' SELECT :context, source.permissions & %2$d, source.idRoles FROM %1$s source'
                    . ' WHERE source.context = :source AND (source.permissions & %3$d) <> 0'
                    . ' AND NOT EXISTS (SELECT 1 FROM %1$s existing WHERE existing.idRoles = source.idRoles AND existing.context = :context)',
                    self::TABLE,
                    $bits,
                    self::VIEW,
                ),
                [
                    'context' => $context,
                    'source' => $source,
                ],
            );
        }
    }

    // Rolling back must not take away permissions an administrator may have granted since.
    #[\Override]
    public function down(Schema $schema): void
    {
    }
}
