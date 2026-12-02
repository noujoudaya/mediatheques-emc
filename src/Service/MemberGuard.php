<?php

namespace App\Service;

use App\Entity\Member;
use App\Enum\MemberStatus;
use App\Exception\BusinessRuleException;
use App\Repository\PenaltyRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Blocages communs au prêt, à la prolongation et à la réservation (DECISIONS.md, « Blocage ») :
 * compte suspendu, abonnement expiré, impayés ≥ 20 MAD. Le retour reste toujours possible.
 */
final class MemberGuard
{
    public function __construct(
        private readonly PenaltyRepository $penalties,
        #[Autowire(param: 'app.blocking_debt_cents')] private readonly int $blockingDebtCents,
    ) {
    }

    public function assertNotBlocked(Member $member, \DateTimeImmutable $now): void
    {
        if (MemberStatus::SUSPENDED === $member->getStatus()) {
            throw new BusinessRuleException('Le compte de cet adhérent est suspendu.');
        }
        // Comparaison de dates calendaires (Y-m-d) : indépendante du fuseau horaire. Valable jusqu'au dernier jour inclus.
        if ($member->getMembershipEndsAt()->format('Y-m-d') < $now->format('Y-m-d')) {
            throw new BusinessRuleException(sprintf("L'abonnement de cet adhérent a expiré le %s.", $member->getMembershipEndsAt()->format('d/m/Y')));
        }
        $debt = $this->penalties->sumUnpaidCentsForMember($member);
        if ($debt >= $this->blockingDebtCents) {
            throw new BusinessRuleException(sprintf('Pénalités impayées : %s MAD (blocage à partir de %s MAD).', self::mad($debt), self::mad($this->blockingDebtCents)));
        }
    }

    public static function mad(int $cents): string
    {
        return number_format($cents / 100, 2, ',', ' ');
    }
}
