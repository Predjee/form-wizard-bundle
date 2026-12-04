<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Unit\Shared;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Yiggle\FormWizardBundle\Tests\Support\PHPStan\SqlLiteralStringRule;

/**
 * @extends RuleTestCase<SqlLiteralStringRule>
 */
final class SqlLiteralStringRuleTest extends RuleTestCase
{
    public function testConcatenatedQueryTextFailsAnalysis(): void
    {
        $this->analyse([__DIR__ . '/../../Fixtures/PHPStan/sql-literal-string.php'], [
            [$this->message('andWhere'), 16],
            [$this->message('having'), 17],
            [$this->message('orWhere'), 23],
            [$this->message('executeStatement'), 29],
            [$this->message('fetchAllAssociative'), 30],
            [$this->message('createQuery'), 36],
        ]);
    }

    protected function getRule(): Rule
    {
        return new SqlLiteralStringRule();
    }

    private function message(string $method): string
    {
        return \sprintf(
            'Query text passed to %s() must be a literal string; bind values as parameters instead of concatenating them.',
            $method,
        );
    }
}
