<?php

namespace App\Entity;

use App\Enum\MemberStatus;
use App\Repository\MemberRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Adhérent du réseau : formule, site de rattachement et compte de connexion. */
#[ORM\Entity(repositoryClass: MemberRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_member_card_number', columns: ['card_number'])]
#[ORM\Index(name: 'idx_member_status', columns: ['status'])]
#[ORM\Index(name: 'idx_member_membership_ends_at', columns: ['membership_ends_at'])]
#[ORM\Index(name: 'idx_member_last_name', columns: ['last_name', 'first_name'])]
#[UniqueEntity('cardNumber', message: 'Ce numéro de carte est déjà attribué.')]
class Member
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /** Côté propriétaire de la relation 1–1 : la colonne user_id (unique) est ici. */
    #[ORM\OneToOne(cascade: ['persist'])] // le compte est créé en même temps que l'adhérent
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Assert\Valid] // valide aussi le compte (e-mail unique et bien formé)
    private ?User $user = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?MembershipPlan $plan = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Site $homeSite = null;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 20)]
    private ?string $cardNumber = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $firstName = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    private ?string $lastName = null;

    /** Fin de validité de l'abonnement : au-delà, plus de prêt ni de réservation. */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $membershipEndsAt = null;

    #[ORM\Column(length: 20, enumType: MemberStatus::class)]
    private MemberStatus $status = MemberStatus::ACTIVE;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getPlan(): ?MembershipPlan
    {
        return $this->plan;
    }

    public function setPlan(MembershipPlan $plan): static
    {
        $this->plan = $plan;

        return $this;
    }

    public function getHomeSite(): ?Site
    {
        return $this->homeSite;
    }

    public function setHomeSite(Site $homeSite): static
    {
        $this->homeSite = $homeSite;

        return $this;
    }

    public function getCardNumber(): ?string
    {
        return $this->cardNumber;
    }

    public function setCardNumber(string $cardNumber): static
    {
        $this->cardNumber = $cardNumber;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): static
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): static
    {
        $this->lastName = $lastName;

        return $this;
    }

    public function getFullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }

    public function getMembershipEndsAt(): ?\DateTimeImmutable
    {
        return $this->membershipEndsAt;
    }

    public function setMembershipEndsAt(\DateTimeImmutable $membershipEndsAt): static
    {
        $this->membershipEndsAt = $membershipEndsAt;

        return $this;
    }

    public function getStatus(): MemberStatus
    {
        return $this->status;
    }

    public function setStatus(MemberStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function __toString(): string
    {
        return $this->getFullName().' ('.$this->cardNumber.')';
    }
}
