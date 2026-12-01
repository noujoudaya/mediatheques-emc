<?php

namespace App\Entity;

use App\Enum\EditionRole;
use App\Repository\EditionContributionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Table de liaison Édition ↔ Contributeur : traducteur ou illustrateur,
 * qui dépendent de l'édition et non de l'œuvre.
 */
#[ORM\Entity(repositoryClass: EditionContributionRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_edition_contribution', columns: ['edition_id', 'contributor_id', 'role'])]
class EditionContribution
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'contributions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Edition $edition = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Contributor $contributor = null;

    #[ORM\Column(length: 20, enumType: EditionRole::class)]
    #[Assert\NotNull]
    private ?EditionRole $role = null;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    private int $position = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEdition(): ?Edition
    {
        return $this->edition;
    }

    public function setEdition(?Edition $edition): static
    {
        $this->edition = $edition;

        return $this;
    }

    public function getContributor(): ?Contributor
    {
        return $this->contributor;
    }

    public function setContributor(Contributor $contributor): static
    {
        $this->contributor = $contributor;

        return $this;
    }

    public function getRole(): ?EditionRole
    {
        return $this->role;
    }

    public function setRole(EditionRole $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }
}
