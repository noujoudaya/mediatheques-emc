<?php

namespace App\Entity;

use App\Repository\LoanRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Prêt d'un exemplaire à un adhérent.
 *
 * Invariant garanti PAR LA BASE : un exemplaire a au plus un prêt ouvert.
 * MySQL n'a pas d'index unique partiel (« UNIQUE ... WHERE returned_at IS NULL »).
 * On ajoute donc la colonne active_copy_id, UNIQUE :
 *   - prêt ouvert  → active_copy_id = id de l'exemplaire ;
 *   - prêt rendu   → active_copy_id = NULL (un index unique MySQL accepte plusieurs NULL).
 * Un second prêt ouvert sur le même exemplaire viole l'index et l'INSERT échoue.
 * La colonne n'a pas de setter : elle est synchronisée par setCopy() et setReturnedAt().
 */
#[ORM\Entity(repositoryClass: LoanRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_loan_active_copy', columns: ['active_copy_id'])]
#[ORM\Index(name: 'idx_loan_member_returned', columns: ['member_id', 'returned_at'])]
#[ORM\Index(name: 'idx_loan_due_at', columns: ['due_at'])]
#[ORM\Index(name: 'idx_loan_returned_at', columns: ['returned_at'])]
#[ORM\Index(name: 'idx_loan_loaned_at', columns: ['loaned_at'])]
class Loan
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Member $member = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Copy $copy = null;

    /** Même exemplaire que $copy tant que le prêt est ouvert, NULL une fois rendu. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'active_copy_id', nullable: true)]
    private ?Copy $activeCopy = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $loanedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $dueAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $returnedAt = null;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    private int $renewalCount = 0;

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

    public function getCopy(): ?Copy
    {
        return $this->copy;
    }

    public function setCopy(Copy $copy): static
    {
        $this->copy = $copy;
        $this->syncActiveCopy();

        return $this;
    }

    public function getActiveCopy(): ?Copy
    {
        return $this->activeCopy;
    }

    public function getLoanedAt(): ?\DateTimeImmutable
    {
        return $this->loanedAt;
    }

    public function setLoanedAt(\DateTimeImmutable $loanedAt): static
    {
        $this->loanedAt = $loanedAt;

        return $this;
    }

    public function getDueAt(): ?\DateTimeImmutable
    {
        return $this->dueAt;
    }

    public function setDueAt(\DateTimeImmutable $dueAt): static
    {
        $this->dueAt = $dueAt;

        return $this;
    }

    public function getReturnedAt(): ?\DateTimeImmutable
    {
        return $this->returnedAt;
    }

    public function setReturnedAt(?\DateTimeImmutable $returnedAt): static
    {
        $this->returnedAt = $returnedAt;
        $this->syncActiveCopy();

        return $this;
    }

    public function isReturned(): bool
    {
        return null !== $this->returnedAt;
    }

    public function isOverdue(\DateTimeImmutable $now): bool
    {
        return !$this->isReturned() && $now > $this->dueAt;
    }

    public function getRenewalCount(): int
    {
        return $this->renewalCount;
    }

    public function setRenewalCount(int $renewalCount): static
    {
        $this->renewalCount = $renewalCount;

        return $this;
    }

    private function syncActiveCopy(): void
    {
        $this->activeCopy = $this->isReturned() ? null : $this->copy;
    }
}
