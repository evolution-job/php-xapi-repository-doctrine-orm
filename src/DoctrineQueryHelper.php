<?php

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\Repository\ORM;

use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\QueryBuilder;
use XApi\Repository\Doctrine\Mapping\Context;
use XApi\Repository\Doctrine\Mapping\StatementObject;
use XApi\Repository\Doctrine\Mapping\Verb;

/**
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
abstract class DoctrineQueryHelper
{
    public static function findActor(QueryBuilder $queryBuilder, ?StatementObject $statementObject): ?StatementObject
    {
        if (!$statementObject instanceof StatementObject) {
            return $statementObject;
        }

        if ($statementObject->type !== StatementObject::TYPE_AGENT) {
            return $statementObject;
        }

        $identifiers = array_filter([
            'accountHomePage' => $statementObject->accountHomePage,
            'accountName'     => $statementObject->accountName,
            'mbox'            => $statementObject->mbox,
            'mboxSha1Sum'     => $statementObject->mboxSha1Sum,
            'openId'          => $statementObject->openId,
        ], self::isFilled(...));

        if ([] === $identifiers) {
            return $statementObject;
        }

        $queryBuilder
            ->select('o')
            ->from(StatementObject::class, 'o')
            ->andWhere($queryBuilder->expr()->eq('o.type', ':objectType'))
            ->setParameter('objectType', StatementObject::TYPE_AGENT)
            ->orderBy('o.identifier', 'ASC');

        $criteria = $identifiers + array_filter(['name' => $statementObject->name], self::isFilled(...));

        foreach ($criteria as $field => $value) {
            $queryBuilder
                ->andWhere($queryBuilder->expr()->eq('o.' . $field, ':' . $field))
                ->setParameter($field, $value);
        }

        if ($actors = $queryBuilder->getQuery()->getResult()) {
            return $actors[0]; // Link with first found
        }

        return $statementObject;
    }

    public static function findActivityStatementObject(QueryBuilder $queryBuilder, ?StatementObject $statementObject): StatementObject
    {
        if (!$statementObject instanceof StatementObject) {
            return $statementObject;
        }

        if ($statementObject->type !== StatementObject::TYPE_ACTIVITY) {
            return $statementObject;
        }

        $queryBuilder
            ->select('o')
            ->from(StatementObject::class, 'o')
            ->andWhere($queryBuilder->expr()->eq('o.activityId', ':activityId'))
            ->andWhere($queryBuilder->expr()->eq('o.type', ':objectType'))
            ->setParameter('activityId', $statementObject->activityId)
            ->setParameter('objectType', StatementObject::TYPE_ACTIVITY);

        if ($statementObject->hasActivityName) {
            $queryBuilder
                ->andWhere($queryBuilder->expr()->eq('o.hasActivityName', ':hasActivityName'))
                ->setParameter('hasActivityName', $statementObject->hasActivityName);
        }

        if ($statementObject->activityType) {
            $queryBuilder
                ->andWhere($queryBuilder->expr()->eq('o.activityType', ':activityType'))
                ->setParameter('activityType', $statementObject->activityType);
        }

        // Link with first found: popular activities have thousands of rows
        $queryBuilder
            ->orderBy('o.identifier', 'ASC')
            ->setMaxResults(1);

        return $queryBuilder->getQuery()->getOneOrNullResult() ?? $statementObject;
    }

    /**
     * Only a context with the same registration and the same content can be shared.
     */
    public static function findContext(QueryBuilder $queryBuilder, ?Context $context): ?Context
    {
        if (!$context instanceof Context || null === $context->registration || null === $context->fingerprint) {
            return $context;
        }

        $queryBuilder
            ->select('c')
            ->from(Context::class, 'c')
            ->where($queryBuilder->expr()->eq('c.registration', ':registration'))
            ->andWhere($queryBuilder->expr()->eq('c.fingerprint', ':fingerprint'))
            ->setParameter('registration', $context->registration)
            ->setParameter('fingerprint', $context->fingerprint)
            ->orderBy('c.identifier', 'ASC')
            ->setMaxResults(1);

        return $queryBuilder->getQuery()->getOneOrNullResult() ?? $context;
    }

    public static function findVerb(QueryBuilder $queryBuilder, ?Verb $verb): Verb
    {
        if (!$verb instanceof Verb) {
            return $verb;
        }

        $queryBuilder
            ->select('v')
            ->from(Verb::class, 'v')
            ->where($queryBuilder->expr()->eq('v.id', ':id'))
            ->setParameter('id', $verb->id);

        try {
            if ($foundVerb = $queryBuilder->getQuery()->getOneOrNullResult()) {
                if (null !== $verb->display) {
                    $foundVerb->display ??= [];

                    foreach ($verb->display as $languageTag => $display) {
                        if (!array_key_exists($languageTag, $foundVerb->display)) {
                            $foundVerb->display[$languageTag] = $display;
                        }
                    }
                }

                return $foundVerb;
            }
        } catch (NonUniqueResultException) { }

        return $verb;
    }

    private static function isFilled(?string $value): bool
    {
        return null !== $value && '' !== $value;
    }
}
