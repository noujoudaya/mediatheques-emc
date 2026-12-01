<?php

namespace App\Entity;

use App\Enum\CopyStatus;
use App\Repository\CopyRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/** Exemplaire physique d'une édition, rattaché à son site actuel. */
#[ORM\Entity(repositoryClass: CopyRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_copy_barcode', columns: ['barcode'])]
#[ORM\Index(name: 'idx_copy_status', columns: ['status'])]
// « Exemplaires disponibles de cette édition » : la requête la plus fréquente de la circulation.
#[ORM\Index(name: 'idx_copy_edition_status', columns: ['edition_id', 'status'])]
#[UniqueEntity('barcode', message: 'Ce code-barres est déjà attribué.')]
class Copy
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'copies')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Edition $edition = null;

    /** Site où se trouve (ou vers lequel revient) l'exemplaire. Collection « flottante ». */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private ?Site $site = null;

    #[ORM\Column(length: 32)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 32)]
    private ?string $barcode = null;

    #[ORM\Column(length: 20, enumType: CopyStatus::class)]
    private CopyStatus $status = CopyStatus::AVAILABLE;

    /** Prix de remplacement en centimes de MAD (plafond des pénalités). */
    #[ORM\Column(options: ['unsigned' => true])]
    #[Assert\PositiveOrZero]
    private int $replacementPriceCents = 0;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull]
    private ?\DateTimeImmutable $acquiredAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEdition(): ?Edition
    {
        return $this->edition;
    }

    public function setEdition(Edition $edition): static
    {
        $this->edition = $edition;

        return $this;
    }

    public function getSite(): ?Site
    {
        return $this->site;
    }

    public function setSite(Site $site): static
    {
        $this->site = $site;

        return $this;
    }

    public function getBarcode(): ?string
    {
        return $this->barcode;
    }

    public function setBarcode(string $barcode): static
    {
        $this->barcode = $barcode;

        return $this;
    }

    public function getStatus(): CopyStatus
    {
        return $this->status;
    }

    public function setStatus(CopyStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getReplacementPriceCents(): int
    {
        return $this->replacementPriceCents;
    }

    public function setReplacementPriceCents(int $replacementPriceCents): static
    {
        $this->replacementPriceCents = $replacementPriceCents;

        return $this;
    }

    public function getAcquiredAt(): ?\DateTimeImmutable
    {
        return $this->acquiredAt;
    }

    public function setAcquiredAt(\DateTimeImmutable $acquiredAt): static
    {
        $this->acquiredAt = $acquiredAt;

        return $this;
    }

    public function __toString(): string
    {
        return (string) $this->barcode;
    }
}
