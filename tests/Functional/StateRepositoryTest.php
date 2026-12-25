<?php

/*
 * This file is part of the xAPI package.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace XApi\Repository\ORM\Tests\Functional;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Exception\MissingMappingDriverImplementation;
use Doctrine\ORM\Mapping\Driver\XmlDriver;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\ToolsException;
use Doctrine\Persistence\Mapping\Driver\SymfonyFileLocator;
use Doctrine\Persistence\ObjectManager;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Xabbuh\XApi\DataFixtures\ActivityFixtures;
use Xabbuh\XApi\DataFixtures\StateFixtures;
use Xabbuh\XApi\Model\Account;
use Xabbuh\XApi\Model\Agent;
use Xabbuh\XApi\Model\InverseFunctionalIdentifier;
use Xabbuh\XApi\Model\IRI;
use Xabbuh\XApi\Model\IRL;
use Xabbuh\XApi\Model\State as StateModel;
use XApi\Repository\Doctrine\Mapping\State;
use XApi\Repository\Doctrine\Mapping\StatementObject;
use XApi\Repository\Doctrine\Tests\Functional\StateRepositoryTestCase;

/**
 * @author Mathieu Boldo <mathieu.boldo@entrili.com>
 */
class StateRepositoryTest extends StateRepositoryTestCase
{
    public function testFindStatesSinceIsExclusive(): void
    {
        $stateModel = StateFixtures::getMinimalState();
        $state = State::fromModel($stateModel);
        $since = new DateTimeImmutable('2024-01-01T00:00:00+00:00');
        $state->updatedAt = $since;

        $this->objectManager->persist($state);
        $this->objectManager->flush();

        self::assertSame([], $this->repository->findStates($state, $since));
        self::assertCount(1, $this->repository->findStates($state, $since->modify('-1 second')));
    }

    public function testRemoveStateOnlyRemovesTheRequestedState(): void
    {
        $agent = self::accountAgent('learner');
        $this->storeStates($agent, ['r1' => ['s1', 's2'], 'r2' => ['s3']]);

        $this->repository->removeState(self::createState($agent, 's1', 'r1'));

        self::assertSame(['r1/s2', 'r2/s3'], $this->remainingStates());
        self::assertSame(1, $this->countAgents());
    }

    public function testRemoveStateWithoutStateIdIsLimitedToTheRegistration(): void
    {
        $agent = self::accountAgent('learner');
        $this->storeStates($agent, ['r1' => ['s1', 's2'], 'r2' => ['s3']]);

        $this->repository->removeState(self::createState($agent, null, 'r1'));

        self::assertSame(['r2/s3'], $this->remainingStates());
        self::assertSame(1, $this->countAgents());
    }

    public function testRemoveStateKeepsTheAgentOfTheLastState(): void
    {
        $agent = self::accountAgent('learner');
        $this->storeStates($agent, ['r1' => ['s1']]);

        $this->repository->removeState(self::createState($agent, 's1', 'r1'));

        self::assertSame([], $this->remainingStates());
        self::assertSame(1, $this->countAgents());
    }

    #[DataProvider('provideAgentsSharingTheSameName')]
    public function testAgentsSharingTheSameNameAreNotMixedUp(Agent $agent, Agent $otherAgent): void
    {
        $this->storeStates($agent, ['r1' => ['s1']]);

        self::assertNull($this->repository->findState(self::createState($otherAgent, 's1', 'r1')));

        $this->repository->removeState(self::createState($otherAgent, 's1', 'r1'));
        self::assertSame(['r1/s1'], $this->remainingStates());

        $this->repository->removeState(self::createState($agent, 's1', 'r1'));
        self::assertSame([], $this->remainingStates());
    }

    /**
     * @return iterable<string, array{Agent, Agent}>
     */
    public static function provideAgentsSharingTheSameName(): iterable
    {
        yield 'account' => [self::accountAgent('a'), self::accountAgent('b')];
        yield 'account with a special character' => [self::accountAgent('a'), self::accountAgent('%')];
        yield 'mbox' => [
            new Agent(InverseFunctionalIdentifier::withMbox(IRI::fromString('mailto:a@example.org')), 'Same Name'),
            new Agent(InverseFunctionalIdentifier::withMbox(IRI::fromString('mailto:b@example.org')), 'Same Name'),
        ];
        yield 'mbox_sha1sum' => [
            new Agent(InverseFunctionalIdentifier::withMboxSha1Sum(sha1('a')), 'Same Name'),
            new Agent(InverseFunctionalIdentifier::withMboxSha1Sum(sha1('b')), 'Same Name'),
        ];
        yield 'openid' => [
            new Agent(InverseFunctionalIdentifier::withOpenId('https://a.example.org'), 'Same Name'),
            new Agent(InverseFunctionalIdentifier::withOpenId('https://b.example.org'), 'Same Name'),
        ];
    }

    public function testAgentWithoutNameIsReused(): void
    {
        $agent = new Agent(InverseFunctionalIdentifier::withMbox(IRI::fromString('mailto:a@example.org')));

        $this->storeStates($agent, ['r1' => ['s1', 's2']]);

        self::assertSame(1, $this->countAgents());
        self::assertNotNull($this->repository->findState(self::createState($agent, 's1', 'r1')));
    }

    /**
     * @throws MissingMappingDriverImplementation
     * @throws Exception
     * @throws ToolsException
     */
    protected function createObjectManager(): ObjectManager
    {
        $configuration = new Configuration();
        $configuration->setProxyDir(__DIR__ . '/../cache/proxies');
        $configuration->setProxyNamespace('Proxy');

        $symfonyFileLocator = new SymfonyFileLocator([__DIR__ . '/../../metadata' => 'XApi\Repository\Doctrine\Mapping'], '.orm.xml');
        $xmlDriver = new XmlDriver($symfonyFileLocator);
        $configuration->setMetadataDriverImpl($xmlDriver);

        $params = [
            'driver' => 'sqlite3',
            'memory' => true,
            'url'    => 'sqlite3:///:memory:',
        ];
        $connection = DriverManager::getConnection($params, $configuration);

        $entityManager = new EntityManager($connection, $configuration);

        // Create Schema
        $schemaTool = new SchemaTool($entityManager);
        $schemaTool->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        return $entityManager;
    }

    protected function getStateClassName(): string
    {
        return State::class;
    }

    #[Override]
    protected function cleanDatabase(): void
    {
        /** @var Connection $connection */
        $connection = $this->objectManager->getConnection();
        $databasePlatform = $connection->getDatabasePlatform();

        // Remove All
        $metadata = $this->objectManager->getMetadataFactory()->getAllMetadata();
        foreach ($metadata as $classMetadata) {
            $query = $databasePlatform->getTruncateTableSQL(
                $this->objectManager->getClassMetadata($classMetadata->getName())->getTableName()
            );

            $connection->executeStatement($query);
        }

        parent::cleanDatabase();
    }

    private static function accountAgent(string $accountName): Agent
    {
        return new Agent(
            InverseFunctionalIdentifier::withAccount(new Account($accountName, IRL::fromString('https://example.org'))),
            'Same Name'
        );
    }

    private static function createState(Agent $agent, ?string $stateId, string $registrationId): State
    {
        return State::fromModel(new StateModel(ActivityFixtures::getTypicalActivity(), $agent, $stateId, $registrationId, 'data', 'text/plain'));
    }

    private function countAgents(): int
    {
        return $this->objectManager->getRepository(StatementObject::class)->count(['type' => StatementObject::TYPE_AGENT]);
    }

    /**
     * @return list<string>
     */
    private function remainingStates(): array
    {
        $this->objectManager->clear();

        $states = array_map(
            static fn (State $state): string => $state->registrationId . '/' . $state->stateId,
            $this->repository->findAll()
        );
        sort($states);

        return $states;
    }

    /**
     * @param array<string, list<string>> $stateIds State ids by registration
     */
    private function storeStates(Agent $agent, array $stateIds): void
    {
        foreach ($stateIds as $registrationId => $ids) {
            foreach ($ids as $stateId) {
                $this->repository->storeState(self::createState($agent, $stateId, $registrationId));
            }
        }

        $this->objectManager->clear();
    }
}
