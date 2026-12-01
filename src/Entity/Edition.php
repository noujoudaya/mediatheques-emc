<?php

namespace App\Entity;

use App\Enum\EditionDataStatus;
use App\Repository\EditionRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Édition : publication précise d'une œuvre (ISBN, éditeur, langue).
 * C'est la notice que l'adhérent consulte et réserve.
 */
#[ORM\Entity(repositoryClass: EditionRepository::class)]
// ISBN unique mais NULL autorisé (DVD, documents anciens) : MySQL accepte plusieurs NULL dans un index unique.
#[ORM\UniqueConstraint(name: 'uniq_edition_isbn', columns: ['isbn'])]
#[ORM\Index(name: 'idx_edition_data_status', columns: ['data_status'])]
#[UniqueEntity('isbn', message: 'Une édition avec cet ISBN existe déjà.')]
class Edition
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'editions')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Work $work = null;

    /** ISBN-13 normalisé (chiffres uniquement). */
    #[ORM\Column(length: 13, nullable: true)]
    #[Assert\Isbn(type: Assert\Isbn::ISBN_13)]
    private ?string $isbn = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    private ?string $publisher = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true, options: ['unsigned' => true])]
    #[Assert\Range(min: 1400, max: 2100)]
    private ?int $year = null;

    /** Code de langue ISO 639-1 (fr, ar, en...). */
    #[ORM\Column(length: 10)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 10)]
    private ?string $language = 'fr';

    #[ORM\Column(length: 255, nullable: true)]
    #[Assert\Url]
    #[Assert\Length(max: 255)]
    private ?string $coverUrl = null;

    /** Identifiant Open Library (traçabilité des imports). */
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $olid = null;

    #[ORM\Column(length: 20, enumType: EditionDataStatus::class)]
    private EditionDataStatus $dataStatus = EditionDataStatus::COMPLETE;

    /** @var Collection<int, Copy> */
    #[ORM\OneToMany(targetEntity: Copy::class, mappedBy: 'edition')]
    private Collection $copies;

    /** @var Collection<int, EditionContribution> */
    #[ORM\OneToMany(targetEntity: EditionContribution::class, mappedBy: 'edition', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $contributions;

    public function __construct()
    {
        $this->copies = new ArrayCollection();
        $this->contributions = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWork(): ?Work
    {
        return $this->work;
    }

    public function setWork(Work $work): static
    {
        $this->work = $work;

        return $this;
    }

    public function getIsbn(): ?string
    {
        return $this->isbn;
    }

    public function setIsbn(?string $isbn): static
    {
        $this->isbn = $isbn;

        return $this;
    }

    public function getPublisher(): ?string
    {
        return $this->publisher;
    }

    public function setPublisher(?string $publisher): static
    {
        $this->publisher = $publisher;

        return $this;
    }

    public function getYear(): ?int
    {
        return $this->year;
    }

    public function setYear(?int $year): static
    {
        $this->year = $year;

        return $this;
    }

    public function getLanguage(): ?string
    {
        return $this->language;
    }

    public function setLanguage(string $language): static
    {
        $this->language = $language;

        return $this;
    }

    public function getCoverUrl(): ?string
    {
        return $this->coverUrl;
    }

    public function setCoverUrl(?string $coverUrl): static
    {
        $this->coverUrl = $coverUrl;

        return $this;
    }

    public function getOlid(): ?string
    {
        return $this->olid;
    }

    public function setOlid(?string $olid): static
    {
        $this->olid = $olid;

        return $this;
    }

    public function getDataStatus(): EditionDataStatus
    {
        return $this->dataStatus;
    }

    public function setDataStatus(EditionDataStatus $dataStatus): static
    {
        $this->dataStatus = $dataStatus;

        return $this;
    }

    /** @return Collection<int, Copy> */
    public function getCopies(): Collection
    {
        return $this->copies;
    }

    /** @return Collection<int, EditionContribution> */
    public function getContributions(): Collection
    {
        return $this->contributions;
    }

    public function addContribution(EditionContribution $contribution): static
    {
        if (!$this->contributions->contains($contribution)) {
            $this->contributions->add($contribution);
            $contribution->setEdition($this);
        }

        return $this;
    }

    public function removeContribution(EditionContribution $contribution): static
    {
        $this->contributions->removeElement($contribution);

        return $this;
    }

    public function __toString(): string
    {
        $label = (string) $this->work?->getTitle();
        if (null !== $this->publisher) {
            $label .= ' ('.$this->publisher.($this->year ? ', '.$this->year : '').')';
        }

        return $label;
    }
}
