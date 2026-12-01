<?php

namespace App\Entity;

use App\Enum\PenaltyType;
use App\Repository\PenaltyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Pénalité due par un adhérent (retard, perte, dégradation). Montant en centimes de MAD. */
#[ORM\Entity(repositoryClass: PenaltyRepository::class)]
// Somme des impayés d'un adhérent : WHERE member_id = ? AND paid_at IS NULL.
#[ORM\Index(name: 'idx_penalty_member_paid', columns: ['member_id', 'paid_at'])]
#[ORM\Index(name: 'idx_penalty_created_at', columns: ['created_at'])]
class Penalty
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Member $member = null;

    /** Prêt à l'origine de la pénalité (toujours renseigné en pratique, NULL toléré). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Loan $loan = null;

    #[ORM\Column(length: 20, enumType: PenaltyType::class)]
    private ?PenaltyType $type = null;

    #[ORM\Column(options: ['unsigned' => true])]
    #[Assert\Positive]
    private int $amountCents = 0;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $paidAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMember(): ?Member
    {
        return $this->member;
    }

    public function setMember(Member $member): static
    {
        $this->member = $member;

        return $this;
    }

    public function getLoan(): ?Loan
    {
        return $this->loan;
    }

    public function setLoan(?Loan $loan): static
    {
        $this->loan = $loan;

        return $this;
    }

    public function getType(): ?PenaltyType
    {
        return $this->type;
    }

    public function setType(PenaltyType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function setAmountCents(int $amountCents): static
    {
        $this->amountCents = $amountCents;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getPaidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function setPaidAt(?\DateTimeImmutable $paidAt): static
    {
        $this->paidAt = $paidAt;

        return $this;
    }

    public function isPaid(): bool
    {
        return null !== $this->paidAt;
    }
}
