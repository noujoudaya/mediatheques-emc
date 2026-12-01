<?php

namespace App\Entity;

use App\Repository\MembershipPlanRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Formule d'abonnement : elle fixe les quotas et tarifs (voir DECISIONS.md, règles). */
#[ORM\Entity(repositoryClass: MembershipPlanRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_membership_plan_name', columns: ['name'])]
#[UniqueEntity('name', message: 'Une formule porte déjà ce nom.')]
class MembershipPlan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 50)]
    private ?string $name = null;

    /** Nombre maximal de prêts simultanés. */
    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    #[Assert\Positive]
    private int $maxLoans = 3;

    /** Durée d'un prêt (et d'une prolongation), en jours. */
    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    #[Assert\Positive]
    private int $loanDays = 21;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    private int $maxRenewals = 1;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    private int $maxReservations = 2;

    /** Pénalité de retard par jour, en centimes de MAD. */
    #[ORM\Column(options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    private int $dailyFineCents = 100;

    /** Cotisation annuelle, en centimes de MAD. */
    #[ORM\Column(options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    private int $annualFeeCents = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getMaxLoans(): int
    {
        return $this->maxLoans;
    }

    public function setMaxLoans(int $maxLoans): static
    {
        $this->maxLoans = $maxLoans;

        return $this;
    }

    public function getLoanDays(): int
    {
        return $this->loanDays;
    }

    public function setLoanDays(int $loanDays): static
    {
        $this->loanDays = $loanDays;

        return $this;
    }

    public function getMaxRenewals(): int
    {
        return $this->maxRenewals;
    }

    public function setMaxRenewals(int $maxRenewals): static
    {
        $this->maxRenewals = $maxRenewals;

        return $this;
    }

    public function getMaxReservations(): int
    {
        return $this->maxReservations;
    }

    public function setMaxReservations(int $maxReservations): static
    {
        $this->maxReservations = $maxReservations;

        return $this;
    }

    public function getDailyFineCents(): int
    {
        return $this->dailyFineCents;
    }

    public function setDailyFineCents(int $dailyFineCents): static
    {
        $this->dailyFineCents = $dailyFineCents;

        return $this;
    }

    public function getAnnualFeeCents(): int
    {
        return $this->annualFeeCents;
    }

    public function setAnnualFeeCents(int $annualFeeCents): static
    {
        $this->annualFeeCents = $annualFeeCents;

        return $this;
    }

    public function __toString(): string
    {
        return (string) $this->name;
    }
}
