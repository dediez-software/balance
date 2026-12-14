<?php

declare(strict_types=1);

namespace App\Property\Infrastructure\Persistence\Doctrine\Repository;

use App\Property\Domain\Model\Company\CompanyId;
use App\Property\Domain\Model\Country\CountryId;
use App\Property\Domain\Model\Destination\DestinationId;
use App\Property\Domain\Model\Property\ExternalId;
use App\Property\Domain\Model\Property\ExternalSource;
use App\Property\Domain\Model\Property\OperatingRegime;
use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyFilter;
use App\Property\Domain\Model\Property\PropertyId;
use App\Property\Domain\Model\Property\PropertyRepository;
use App\Property\Domain\Model\Property\PropertyScope;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\UserId;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\When;

#[AsAlias(id: 'repository.property', public: true)]
#[When(env: 'dev')]
#[When(env: 'prod')]
class DoctrinePropertyRepository implements PropertyRepository
{
    public const GEO_PRECISSION = 0.00001;

    public function __construct(private readonly EntityManagerInterface $manager) {}

    public function add(Property $property): void
    {
        $this->manager->persist($property);
        $this->manager->flush();
    }

    public function remove(Property $property): void
    {
        $this->manager->remove($property);
        $this->manager->flush();
    }

    public function find(PropertyId $propertyId): ?Property
    {
        $qb = $this->createQueryBuilderFromFilter(new PropertyFilter());

        return $qb
            ->andWhere(
                $qb->expr()->eq('p.id', ':id'),
            )
            ->setParameter('id', (string) $propertyId)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }

    public function findByName(string $name): ?Property
    {
        $qb = $this->createQueryBuilderFromFilter(new PropertyFilter());

        return $qb
            ->andWhere(
                $qb->expr()->eq('p.name', ':name'),
            )
            ->setParameter('name', $name)
            ->getQuery()
            ->setMaxResults(1)
            ->getOneOrNullResult()
        ;
    }

    public function findByExternalId(ExternalId $externalId): ?Property
    {
        if ($externalId->isEmpty()) {
            return null;
        }

        $qb = $this->createQueryBuilderFromFilter(new PropertyFilter());

        $expr = $qb->expr()->orX();

        if (null != $externalId->bioscore()) {
            $expr->add($qb->expr()->like('p.externalId.bioscore', ':bioscore'));

            $qb->setParameter('bioscore', $externalId->bioscore());
        }

        if (null != $externalId->restel()) {
            $expr->add($qb->expr()->like('p.externalId.restel', ':restel'));

            $qb->setParameter('restel', $externalId->restel());
        }

        if (null != $externalId->hotelbeds()) {
            $expr->add($qb->expr()->like('p.externalId.hotelbeds', ':hotelbeds'));

            $qb->setParameter('hotelbeds', $externalId->hotelbeds());
        }

        return $qb
            ->andWhere(
                $expr,
            )
            ->getQuery()
            ->setMaxResults(1)
            ->getOneOrNullResult()
        ;
    }

    public function findBySourceAndExternalId(ExternalSource $source, ExternalId $externalId): ?Property
    {
        if ($externalId->isEmpty()) {
            return null;
        }

        $qb = $this->createQueryBuilderFromFilter(new PropertyFilter());

        $attribute = $source->attribute();
        $sourceId = $source->id($externalId);

        return $qb
            ->andWhere(
                $qb->expr()->like("p.externalId.{$attribute}", ':sourceId'),
            )
            ->setParameter('sourceId', $sourceId)
            ->getQuery()
            ->setMaxResults(1)
            ->getOneOrNullResult()
        ;
    }

    /** @return Property[] */
    public function findByCompanyId(CompanyId $companyId): array
    {
        $qb = $this->createQueryBuilderFromFilter(new PropertyFilter());

        return (array) $qb
            ->andWhere(
                $qb->expr()->eq('p.companyId', ':companyId'),
            )
            ->setParameter('companyId', (string) $companyId)
            ->getQuery()
            ->getResult()
        ;
    }

    public function findByGeoPosition(string $latitude, string $longitude): ?Property
    {
        $qb = $this->createQueryBuilderFromFilter(new PropertyFilter());

        $latitude = (float) $latitude;
        $longitude = (float) $longitude;

        return $qb
            ->andWhere(
                $qb->expr()->andX(
                    $qb->expr()->between('p.info.latitude', ':min_latitude', ':max_latitude'),
                    $qb->expr()->between('p.info.longitude', ':min_longitude', ':max_longitude'),
                ),
            )
            ->setParameter('min_latitude', $latitude - self::GEO_PRECISSION)
            ->setParameter('max_latitude', $latitude + self::GEO_PRECISSION)
            ->setParameter('min_longitude', $longitude - self::GEO_PRECISSION)
            ->setParameter('max_longitude', $longitude + self::GEO_PRECISSION)
            ->getQuery()
            ->setMaxResults(1)
            ->getOneOrNullResult()
        ;
    }

    private function createQueryBuilderFromFilter(PropertyFilter $filter): QueryBuilder
    {
        $qb = $this->manager->createQueryBuilder();

        $qb->select('p')
            ->from(Property::class, 'p')
            ->where(
                $qb->expr()->orX(
                    $qb->expr()->isNull('p.removed'),
                    $qb->expr()->eq('p.removed', ':removed'),
                ),
            )
            ->setParameter('removed', false, Types::BOOLEAN)
        ;

        if (!empty($filter->name)) {
            $qb
                ->andWhere(
                    $qb->expr()->like('p.name', ':name'),
                )
                ->setParameter('name', "%{$filter->name}%")
            ;
        }

        if ($filter->destinationId instanceof DestinationId) {
            $qb
                ->andWhere(
                    $qb->expr()->eq('p.info.destinationId', ':destinationId'),
                )
                ->setParameter('destinationId', $filter->destinationId)
            ;
        }

        if ($filter->countryId instanceof CountryId) {
            $qb
                ->andWhere(
                    $qb->expr()->eq('p.info.countryId', ':countryId'),
                )
                ->setParameter('countryId', $filter->countryId)
            ;
        }

        if ($filter->accountId instanceof AccountId) {
            $qb
                ->andWhere(
                    $qb->expr()->eq('p.accountId', ':accountId'),
                )
                ->setParameter('accountId', $filter->accountId)
            ;
        }

        if (null !== $filter->accountIds) {
            if ([] === $filter->accountIds) {
                $qb->andWhere('1 = 0');
            } else {
                $qb
                    ->andWhere(
                        $qb->expr()->in('p.accountId', ':accountIds'),
                    )
                    ->setParameter('accountIds', array_map(static fn(AccountId $accountId): string => (string) $accountId, $filter->accountIds))
                ;
            }
        }

        if ($filter->scope instanceof PropertyScope) {
            $this->applyScope($qb, $filter->scope);
        }

        if ($filter->operatingRegime instanceof OperatingRegime) {
            $qb
                ->andWhere(
                    $qb->expr()->eq('p.operatingRegime', ':operatingRegime'),
                )
                ->setParameter('operatingRegime', $filter->operatingRegime->value)
            ;
        }

        if ($filter->managerId instanceof UserId) {
            $qb
                ->innerJoin('p.managers', 'm')
                ->andWhere(
                    $qb->expr()->eq('m.userId', ':managerId'),
                )
                ->setParameter('managerId', $filter->managerId)
            ;
        }

        $way = 'ASC' === $filter->orderWay ? 'ASC' : 'DESC';

        match ($filter->orderBy) {
            'registeredAt' => $qb->orderBy('p.registeredAt', $way),
            default => $qb->orderBy('p.name', $way),
        };

        return $qb;
    }

    private function applyScope(QueryBuilder $qb, PropertyScope $scope): void
    {
        if ($scope->isEmpty()) {
            $qb->andWhere('1 = 0');

            return;
        }

        $expr = $qb->expr()->orX();

        if ([] !== $scope->accountIds) {
            $expr->add($qb->expr()->in('p.accountId', ':scopeAccountIds'));
            $qb->setParameter('scopeAccountIds', array_map(static fn(AccountId $accountId): string => (string) $accountId, $scope->accountIds));
        }

        if ([] !== $scope->propertyIds) {
            $expr->add($qb->expr()->in('p.id', ':scopePropertyIds'));
            $qb->setParameter('scopePropertyIds', array_map(static fn(PropertyId $propertyId): string => (string) $propertyId, $scope->propertyIds));
        }

        $qb->andWhere($expr);
    }

    /** @return Property[] */
    public function findByFilter(PropertyFilter $filter): array
    {
        $qb = $this->createQueryBuilderFromFilter($filter);

        $query = $qb->getQuery();

        if ($filter->limit > 0) {
            $query
                ->setMaxResults($filter->limit)
                ->setFirstResult($filter->page * $filter->limit)
            ;
        }

        return (array) $query->getResult();
    }

    public function totalResultsByFilter(PropertyFilter $filter): int
    {
        $qb = $this->createQueryBuilderFromFilter($filter);

        return (int) $qb->select('COUNT(DISTINCT p)')
            ->getQuery()
            ->getSingleScalarResult()
        ;
    }
}
