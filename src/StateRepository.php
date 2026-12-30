<?php

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\Repository\ORM;

use DateTimeImmutable;
use Doctrine\ORM\EntityRepository;
use XApi\Repository\Doctrine\Mapping\State;
use XApi\Repository\Doctrine\Repository\Mapping\StateRepository as BaseStateRepository;

/**
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
final class StateRepository extends EntityRepository implements BaseStateRepository
{
    /**
     * {@inheritdoc}
     */
    public function findState(State $state): ?State
    {
        if ($agent = DoctrineQueryHelper::findActor($this->getEntityManager()->createQueryBuilder(), $state->agent)) {
            $state->agent = $agent;
        }

        $criteria = [
            'activityId' => $state->activityId,
            'agent'      => $state->agent,
            'stateId'    => $state->stateId,
        ];

        if ($state->registrationId) {
            $criteria['registrationId'] = $state->registrationId;
        }

        return $this->findOneBy($criteria);
    }

    /**
     * {@inheritdoc}
     */
    public function findStates(State $state, ?DateTimeImmutable $since = null): array
    {
        if ($agent = DoctrineQueryHelper::findActor($this->getEntityManager()->createQueryBuilder(), $state->agent)) {
            $state->agent = $agent;
        }

        $criteria = [
            'activityId' => $state->activityId,
            'agent'      => $state->agent
        ];

        if ($state->registrationId) {
            $criteria['registrationId'] = $state->registrationId;
        }

        if (null === $since) {
            return $this->findBy($criteria);
        }

        $queryBuilder = $this->createQueryBuilder('state');
        foreach ($criteria as $field => $value) {
            $queryBuilder
                ->andWhere(sprintf('state.%s = :%s', $field, $field))
                ->setParameter($field, $value);
        }

        return $queryBuilder
            ->andWhere('state.updatedAt > :since')
            ->setParameter('since', $since)
            ->getQuery()
            ->getResult();
    }

    /**
     * Without a stateId, all matching States are removed.
     *
     * {@inheritdoc}
     */
    public function removeState(State $state, bool $flush = true): void
    {
        $states = null === $state->stateId
            ? $this->findStates($state)
            : array_filter([$this->findState($state)]);

        foreach ($states as $foundState) {
            $this->getEntityManager()->remove($foundState);
        }

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * {@inheritdoc}
     */
    public function storeState(State $state, $flush = true): void
    {
        if ($agent = DoctrineQueryHelper::findActor($this->getEntityManager()->createQueryBuilder(), $state->agent)) {
            $state->agent = $agent;
        }

        // The complete key: a state without registration must not replace the state of a registration
        $state->registrationId ??= '';
        $foundState = $this->findOneBy([
            'activityId'     => $state->activityId,
            'agent'          => $state->agent,
            'registrationId' => $state->registrationId,
            'stateId'        => $state->stateId,
        ]);
        $now = new DateTimeImmutable();

        if ($foundState instanceof State) { // Update
            $foundState->data = $state->data;
            $foundState->contentType = $state->contentType;
            $foundState->updatedAt = $now;
            $this->getEntityManager()->persist($foundState);
        } else {
            $state->updatedAt = $now;
            $this->getEntityManager()->persist($state);
        }

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}