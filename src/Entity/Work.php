<?php

namespace App\Entity;

use App\Enum\WorkType;
use App\Repository\WorkRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Œuvre : la création intellectuelle, indépendamment de ses éditions. */
#[ORM\Entity(repositoryClass: WorkRepository::class)]
#[ORM\Index(name: 'idx_work_title', columns: ['title'])]
#[ORM\Index(name: 'idx_work_type', columns: ['type'])]
class Work
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private ?string $title = null;

    #[ORM\Column(length: 10, enumType: WorkType::class)]
    #[Assert\NotNull]
    private ?WorkType $type = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $summary = null;

    /** @var Collection<int, Edition> */
    #[ORM\OneToMany(targetEntity: Edition::class, mappedBy: 'work')]
    private Collection $editions;

    /** @var Collection<int, WorkContribution> */
    #[ORM\OneToMany(targetEntity: WorkContribution::class, mappedBy: 'work', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $contributions;

    public function __construct()
    {
        $this->editions = new ArrayCollection();
        $this->contributions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getType(): ?WorkType
    {
        return $this->type;
    }

    public function setType(WorkType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function setSummary(?string $summary): static
    {
        $this->summary = $summary;

        return $this;
    }

    /** @return Collection<int, Edition> */
    public function getEditions(): Collection
    {
        return $this->editions;
    }

    /** @return Collection<int, WorkContribution> */
    public function getContributions(): Collection
    {
        return $this->contributions;
    }

    public function addContribution(WorkContribution $contribution): static
    {
        if (!$this->contributions->contains($contribution)) {
            $this->contributions->add($contribution);
            $contribution->setWork($this);
        }

        return $this;
    }

    public function removeContribution(WorkContribution $contribution): static
    {
        $this->contributions->removeElement($contribution);

        return $this;
    }

    /** Auteurs ou réalisateurs dans l'ordre de citation, pour l'affichage. */
    public function getAuthorsLabel(): string
    {
        return implode(', ', $this->contributions->map(fn (WorkContribution $c) => $c->getContributor()?->getFullName())->toArray());
    }

    public function __toString(): string
    {
        return (string) $this->title;
    }
}
