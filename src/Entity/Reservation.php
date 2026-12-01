<?php

namespace App\Entity;

use App\Enum\ReservationStatus;
use App\Repository\ReservationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Réservation d'une édition par un adhérent, avec file d'attente par date de création.
 *
 * Même technique que Loan::activeCopy : active_key = "memberId-editionId" tant que la
 * réservation est active (WAITING ou READY), NULL une fois clôturée. L'index unique
 * empêche un adhérent de réserver deux fois la même notice.
 */
#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_reservation_active_key', columns: ['active_key'])]
// File d'attente d'une édition : WHERE edition_id = ? AND status = 'WAITING' ORDER BY created_at.
#[ORM\Index(name: 'idx_reservation_queue', columns: ['edition_id', 'status', 'created_at'])]
#[ORM\Index(name: 'idx_reservation_status', columns: ['status'])]
#[ORM\Index(name: 'idx_reservation_hold_until', columns: ['hold_until'])]
class Reservation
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
    private ?Edition $edition = null;

    /** Site où l'adhérent viendra retirer le document (DECISIONS.md, question 2). */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private ?Site $pickupSite = null;

    /** Exemplaire mis de côté (ou en transit) pour cette réservation. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?Copy $assignedCopy = null;

    #[ORM\Column(length: 20, enumType: ReservationStatus::class)]
    private ReservationStatus $status = ReservationStatus::WAITING;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $createdAt = null;

    /** Arrivée de l'exemplaire au site de retrait (passage à READY). */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $readyAt = null;

    /** Fin du délai de retrait (readyAt + app.hold_days). */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $holdUntil = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $activeKey = null;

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
        $this->syncActiveKey();

        return $this;
    }

    public function getEdition(): ?Edition
    {
        return $this->edition;
    }

    public function setEdition(Edition $edition): static
    {
        $this->edition = $edition;
        $this->syncActiveKey();

        return $this;
    }

    public function getPickupSite(): ?Site
    {
        return $this->pickupSite;
    }

    public function setPickupSite(Site $pickupSite): static
    {
        $this->pickupSite = $pickupSite;

        return $this;
    }

    public function getAssignedCopy(): ?Copy
    {
        return $this->assignedCopy;
    }

    public function setAssignedCopy(?Copy $assignedCopy): static
    {
        $this->assignedCopy = $assignedCopy;

        return $this;
    }

    public function getStatus(): ReservationStatus
    {
        return $this->status;
    }

    public function setStatus(ReservationStatus $status): static
    {
        $this->status = $status;
        $this->syncActiveKey();

        return $this;
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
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

    public function getReadyAt(): ?\DateTimeImmutable
    {
        return $this->readyAt;
    }

    public function setReadyAt(?\DateTimeImmutable $readyAt): static
    {
        $this->readyAt = $readyAt;

        return $this;
    }

    public function getHoldUntil(): ?\DateTimeImmutable
    {
        return $this->holdUntil;
    }

    public function setHoldUntil(?\DateTimeImmutable $holdUntil): static
    {
        $this->holdUntil = $holdUntil;

        return $this;
    }

    public function getActiveKey(): ?string
    {
        return $this->activeKey;
    }

    /**
     * Les identifiants doivent exister : l'adhérent et l'édition sont enregistrés
     * en base avant toute réservation (cas normal dans l'application et les fixtures).
     */
    private function syncActiveKey(): void
    {
        if (!$this->status->isActive()) {
            $this->activeKey = null;

            return;
        }
        if (null === $this->member || null === $this->edition) {
            return;
        }
        if (null === $this->member->getId() || null === $this->edition->getId()) {
            throw new \LogicException('L\'adhérent et l\'édition doivent être enregistrés avant de créer une réservation.');
        }
        $this->activeKey = $this->member->getId().'-'.$this->edition->getId();
    }
}
