<?php

declare(strict_types=1);

namespace Yiggle\FormWizardBundle\Tests\Fixtures\PHPStan;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;

function ormQueryBuilder(QueryBuilder $queryBuilder, string $name): void
{
    $queryBuilder->where('f.name = :name')->setParameter('name', $name);
    $queryBuilder->andWhere($queryBuilder->expr()->eq('f.name', ':name'));
    $queryBuilder->orWhere('f.name = :a', 'f.name = :b');
    $queryBuilder->andWhere("f.name = '" . $name . "'");
    $queryBuilder->having('COUNT(f.id) > 1', "f.name = '{$name}'");
}

function dbalQueryBuilder(\Doctrine\DBAL\Query\QueryBuilder $queryBuilder, string $column): void
{
    $queryBuilder->where('id = :id');
    $queryBuilder->orWhere($column . ' = 1');
}

function connection(Connection $connection, string $table, int $id): void
{
    $connection->fetchOne('SELECT 1 FROM fw_wizard_form WHERE id = ?', [$id]);
    $connection->executeStatement('DELETE FROM ' . $table);
    $connection->fetchAllAssociative(\sprintf('SELECT * FROM %s', $table));
}

function entityManager(EntityManagerInterface $entityManager, string $where): void
{
    $entityManager->createQuery('SELECT f FROM Form f');
    $entityManager->createQuery('SELECT f FROM Form f WHERE ' . $where);
}
