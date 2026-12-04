<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Support\PHPStan;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\QueryBuilder as DbalQueryBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder as OrmQueryBuilder;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;

/**
 * Query text must be written in code (ADR 006, FW-982): values go in as parameters, never concatenated.
 *
 * @internal
 *
 * @implements Rule<MethodCall>
 */
final class SqlLiteralStringRule implements Rule
{
    /**
     * Class => method name pattern => whether every argument is query text (true) or only the first (false).
     */
    private const array ENTRY_POINTS = [
        OrmQueryBuilder::class => [
            '~^(where|andWhere|orWhere|having|andHaving|orHaving)$~' => true,
        ],
        DbalQueryBuilder::class => [
            '~^(where|andWhere|orWhere|having|andHaving|orHaving)$~' => true,
        ],
        Connection::class => [
            '~^(executeQuery|executeStatement|executeCacheQuery|prepare|fetch\w+|iterate\w+)$~' => false,
        ],
        EntityManagerInterface::class => [
            '~^(createQuery|createNativeQuery)$~' => false,
        ],
    ];

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node->name instanceof Identifier || $node->isFirstClassCallable()) {
            return [];
        }

        $method = $node->name->toString();
        $allArguments = $this->allArgumentsAreQueryText($scope->getType($node->var), $method);
        if ($allArguments === null) {
            return [];
        }

        $arguments = $allArguments ? $node->getArgs() : \array_slice($node->getArgs(), 0, 1);
        foreach ($arguments as $argument) {
            if (! $this->isLiteralQueryText($scope->getType($argument->value))) {
                return [
                    RuleErrorBuilder::message(\sprintf(
                        'Query text passed to %s() must be a literal string; bind values as parameters instead of concatenating them.',
                        $method,
                    ))->identifier('yiggle.sqlLiteralString')->build(),
                ];
            }
        }

        return [];
    }

    private function allArgumentsAreQueryText(Type $callee, string $method): ?bool
    {
        foreach (self::ENTRY_POINTS as $class => $patterns) {
            if (! new ObjectType($class)->isSuperTypeOf($callee)->yes()) {
                continue;
            }

            foreach ($patterns as $pattern => $allArguments) {
                if (preg_match($pattern, $method) === 1) {
                    return $allArguments;
                }
            }
        }

        return null;
    }

    private function isLiteralQueryText(Type $type): bool
    {
        foreach ($type instanceof UnionType ? $type->getTypes() : [$type] as $member) {
            if ($member->isArray()->yes()) {
                if (! $this->isLiteralQueryText($member->getIterableValueType())) {
                    return false;
                }

                continue;
            }

            // Null and expression objects carry no query text of their own.
            if ($member->isString()->no()) {
                continue;
            }

            if (! $member->isLiteralString()->yes()) {
                return false;
            }
        }

        return true;
    }
}
