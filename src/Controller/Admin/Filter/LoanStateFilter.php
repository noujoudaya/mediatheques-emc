<?php

namespace App\Controller\Admin\Filter;

use Doctrine\ORM\QueryBuilder;
use EasyCorp\Bundle\EasyAdminBundle\Contracts\Filter\FilterInterface;
use EasyCorp\Bundle\EasyAdminBundle\Dto\EntityDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FieldDto;
use EasyCorp\Bundle\EasyAdminBundle\Dto\FilterDataDto;
use EasyCorp\Bundle\EasyAdminBundle\Filter\FilterTrait;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;

/**
 * Filtre « État » des prêts : en cours, en retard ou rendus.
 * « En retard » dépend de la date du jour, fournie par l'horloge (ClockInterface).
 */
final class LoanStateFilter implements FilterInterface
{
    use FilterTrait;

    public const OPEN = 'open';
    public const OVERDUE = 'overdue';
    public const RETURNED = 'returned';

    private \DateTimeImmutable $now;

    public static function new(string $propertyName, \DateTimeImmutable $now, $label = 'État'): self
    {
        $filter = (new self())
            ->setFilterFqcn(__CLASS__)
            ->setProperty($propertyName)
            ->setLabel($label)
            ->setFormType(ChoiceType::class)
            ->setFormTypeOption('choices', ['En cours' => self::OPEN, 'En retard' => self::OVERDUE, 'Rendus' => self::RETURNED])
            ->setFormTypeOption('expanded', true);
        $filter->now = $now;

        return $filter;
    }

    public function apply(QueryBuilder $queryBuilder, FilterDataDto $filterDataDto, ?FieldDto $fieldDto, EntityDto $entityDto): void
    {
        $alias = $filterDataDto->getEntityAlias();
        match ($filterDataDto->getValue()) {
            self::OPEN => $queryBuilder->andWhere("$alias.returnedAt IS NULL"),
            self::OVERDUE => $queryBuilder->andWhere("$alias.returnedAt IS NULL")->andWhere("$alias.dueAt < :loanStateNow")->setParameter('loanStateNow', $this->now),
            self::RETURNED => $queryBuilder->andWhere("$alias.returnedAt IS NOT NULL"),
            default => null,
        };
    }
}
