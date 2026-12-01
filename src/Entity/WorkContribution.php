<?php

namespace App\Entity;

use App\Enum\WorkRole;
use App\Repository\WorkContributionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Table de liaison « porteuse d'attributs » Œuvre ↔ Contributeur :
 * le rôle (auteur, réalisateur) et l'ordre de citation (position).
 */
#[ORM\Entity(repositoryClass: WorkContributionRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_work_contribution', columns: ['work_id', 'contributor_id', 'role'])]
class WorkContribution
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'contributions')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Work $work = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Contributor $contributor = null;

    #[ORM\Column(length: 20, enumType: WorkRole::class)]
    #[Assert\NotNull]
    private ?WorkRole $role = null;

    #[ORM\Column(type: Types::SMALLINT, options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    private int $position = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWork(): ?Work
    {
        return $this->work;
    }

    public function setWork(?Work $work): static
    {
        $this->work = $work;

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

    public function getRole(): ?WorkRole
    {
        return $this->role;
    }

    public function setRole(WorkRole $role): static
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
