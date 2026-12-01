<?php

namespace App\Tests\DataFixtures;

use Doctrine\Bundle\FixturesBundle\Loader\SymfonyFixturesLoader;
use Doctrine\Common\DataFixtures\Executor\ORMExecutor;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Les données de démonstration respectent les invariants du modèle et les règles de DECISIONS.md.
 * Chaque requête compte les VIOLATIONS d'une règle : on attend 0.
 * Les fixtures sont chargées une seule fois dans la base de test (mediatheque_test).
 */
final class FixturesConsistencyTest extends KernelTestCase
{
    private static bool $loaded = false;

    protected function setUp(): void
    {
        self::bootKernel();
        if (!self::$loaded) {
            $em = self::getContainer()->get(EntityManagerInterface::class);
            /** @var SymfonyFixturesLoader $loader */
            $loader = self::getContainer()->get('doctrine.fixtures.loader');
            (new ORMExecutor($em, new ORMPurger($em)))->execute($loader->getFixtures());
            self::$loaded = true;
        }
    }

    #[DataProvider('invariants')]
    public function testInvariantHolds(string $sql): void
    {
        $violations = (int) self::getContainer()->get(EntityManagerInterface::class)->getConnection()->fetchOne($sql);

        self::assertSame(0, $violations);
    }

    public function testDemoDataIsRichEnough(): void
    {
        $db = self::getContainer()->get(EntityManagerInterface::class)->getConnection();

        self::assertGreaterThanOrEqual(280, (int) $db->fetchOne('SELECT COUNT(*) FROM edition'));
        self::assertGreaterThanOrEqual(650, (int) $db->fetchOne('SELECT COUNT(*) FROM copy'));
        self::assertSame(150, (int) $db->fetchOne('SELECT COUNT(*) FROM `member`'));
        foreach (['ON_LOAN', 'ON_HOLD', 'IN_TRANSIT', 'LOST', 'DAMAGED', 'AVAILABLE'] as $status) {
            self::assertGreaterThan(0, (int) $db->fetchOne('SELECT COUNT(*) FROM copy WHERE status = ?', [$status]), "Aucun exemplaire $status");
        }
        self::assertGreaterThan(0, (int) $db->fetchOne('SELECT COUNT(*) FROM loan WHERE returned_at IS NULL AND due_at < NOW()'), 'Aucun prêt en retard');
        self::assertGreaterThanOrEqual(3, (int) $db->fetchOne("SELECT MAX(n) FROM (SELECT COUNT(*) n FROM reservation WHERE status = 'WAITING' GROUP BY edition_id) q"), 'Aucune file d\'attente');
    }

    /** @return array<string, array{string}> */
    public static function invariants(): array
    {
        return [
            'ON_LOAN sans exactement 1 prêt ouvert' => ["SELECT COUNT(*) FROM copy c WHERE c.status='ON_LOAN' AND (SELECT COUNT(*) FROM loan l WHERE l.copy_id=c.id AND l.returned_at IS NULL)<>1"],
            'prêt ouvert sur exemplaire non ON_LOAN' => ["SELECT COUNT(*) FROM loan l JOIN copy c ON c.id=l.copy_id WHERE l.returned_at IS NULL AND c.status<>'ON_LOAN'"],
            'active_copy_id incohérent' => ["SELECT COUNT(*) FROM loan WHERE (returned_at IS NULL AND (active_copy_id IS NULL OR active_copy_id<>copy_id)) OR (returned_at IS NOT NULL AND active_copy_id IS NOT NULL)"],
            'prêts qui se chevauchent (même exemplaire)' => ["SELECT COUNT(*) FROM loan a JOIN loan b ON a.copy_id=b.copy_id AND a.id<b.id AND a.loaned_at < COALESCE(b.returned_at, NOW()) AND b.loaned_at < COALESCE(a.returned_at, NOW())"],
            'dates de prêt incohérentes' => ["SELECT COUNT(*) FROM loan WHERE due_at<=loaned_at OR returned_at<loaned_at OR loaned_at>NOW() OR returned_at>NOW()"],
            'prêt en cours : quota de la formule dépassé' => ["SELECT COUNT(*) FROM (SELECT m.id FROM `member` m JOIN membership_plan p ON p.id=m.plan_id JOIN loan l ON l.member_id=m.id AND l.returned_at IS NULL GROUP BY m.id, p.max_loans HAVING COUNT(*)>p.max_loans) x"],
            'prêt en cours : adhérent suspendu ou expiré' => ["SELECT COUNT(*) FROM loan l JOIN `member` m ON m.id=l.member_id WHERE l.returned_at IS NULL AND (m.status<>'ACTIVE' OR m.membership_ends_at<=CURDATE())"],
            'prêt en cours : impayés >= 20 MAD à la date du prêt' => ["SELECT COUNT(*) FROM loan l WHERE l.returned_at IS NULL AND (SELECT COALESCE(SUM(p.amount_cents),0) FROM penalty p WHERE p.member_id=l.member_id AND p.created_at<=l.loaned_at AND (p.paid_at IS NULL OR p.paid_at>l.loaned_at))>=2000"],
            'prolongation au-delà du maximum' => ["SELECT COUNT(*) FROM loan l JOIN `member` m ON m.id=l.member_id JOIN membership_plan p ON p.id=m.plan_id WHERE l.renewal_count>p.max_renewals"],
            'réservations actives : quota dépassé' => ["SELECT COUNT(*) FROM (SELECT m.id FROM `member` m JOIN membership_plan p ON p.id=m.plan_id JOIN reservation r ON r.member_id=m.id AND r.status IN ('WAITING','READY') GROUP BY m.id, p.max_reservations HAVING COUNT(*)>p.max_reservations) x"],
            'active_key incohérente' => ["SELECT COUNT(*) FROM reservation WHERE (status IN ('WAITING','READY') AND (active_key IS NULL OR active_key<>CONCAT(member_id,'-',edition_id))) OR (status NOT IN ('WAITING','READY') AND active_key IS NOT NULL)"],
            'ON_HOLD sans réservation READY au site de retrait' => ["SELECT COUNT(*) FROM copy c WHERE c.status='ON_HOLD' AND NOT EXISTS (SELECT 1 FROM reservation r WHERE r.assigned_copy_id=c.id AND r.status='READY' AND r.pickup_site_id=c.site_id)"],
            'READY sans exemplaire ON_HOLD, ou délai dépassé' => ["SELECT COUNT(*) FROM reservation r LEFT JOIN copy c ON c.id=r.assigned_copy_id WHERE r.status='READY' AND (c.status IS NULL OR c.status<>'ON_HOLD' OR r.hold_until<=NOW() OR r.hold_until<>DATE_ADD(r.ready_at, INTERVAL 5 DAY))"],
            'IN_TRANSIT sans exactement 1 transfert en cours' => ["SELECT COUNT(*) FROM copy c WHERE c.status='IN_TRANSIT' AND (SELECT COUNT(*) FROM transfer t WHERE t.copy_id=c.id AND t.status='IN_TRANSIT')<>1"],
            'transfert en cours sur exemplaire non IN_TRANSIT' => ["SELECT COUNT(*) FROM transfer t JOIN copy c ON c.id=t.copy_id WHERE t.status='IN_TRANSIT' AND c.status<>'IN_TRANSIT'"],
            'transfert : sites ou dates incohérents' => ["SELECT COUNT(*) FROM transfer WHERE from_site_id=to_site_id OR received_at<sent_at OR (status='RECEIVED')<>(received_at IS NOT NULL)"],
            'WAITING alors qu un exemplaire est disponible' => ["SELECT COUNT(*) FROM reservation r WHERE r.status='WAITING' AND r.assigned_copy_id IS NULL AND EXISTS (SELECT 1 FROM copy c WHERE c.edition_id=r.edition_id AND c.status='AVAILABLE')"],
            'WAITING : un exemplaire de l édition était libre à la création' => ["SELECT COUNT(*) FROM reservation r WHERE r.status='WAITING' AND r.assigned_copy_id IS NULL AND EXISTS (SELECT 1 FROM copy c WHERE c.edition_id=r.edition_id AND NOT EXISTS (SELECT 1 FROM loan l WHERE l.copy_id=c.id AND l.loaned_at<=r.created_at AND (l.returned_at IS NULL OR l.returned_at>r.created_at)))"],
            'prolongation alors qu une réservation attend' => ["SELECT COUNT(*) FROM loan l JOIN copy c ON c.id=l.copy_id WHERE l.returned_at IS NULL AND l.renewal_count>0 AND EXISTS (SELECT 1 FROM reservation r WHERE r.edition_id=c.edition_id AND r.status='WAITING')"],
            'emprunt et réservation active de la même édition' => ["SELECT COUNT(*) FROM reservation r JOIN loan l ON l.member_id=r.member_id AND l.returned_at IS NULL JOIN copy c ON c.id=l.copy_id AND c.edition_id=r.edition_id WHERE r.status IN ('WAITING','READY')"],
            'LOST sans prêt clôturé + pénalité LOST = prix' => ["SELECT COUNT(*) FROM copy c WHERE c.status='LOST' AND NOT EXISTS (SELECT 1 FROM loan l JOIN penalty p ON p.loan_id=l.id AND p.type='LOST' AND p.amount_cents=c.replacement_price_cents WHERE l.copy_id=c.id AND l.returned_at IS NOT NULL)"],
            'pénalité > prix de remplacement' => ["SELECT COUNT(*) FROM penalty p JOIN loan l ON l.id=p.loan_id JOIN copy c ON c.id=l.copy_id WHERE p.amount_cents>c.replacement_price_cents"],
            'pénalité de retard ≠ jours × tarif' => ["SELECT COUNT(*) FROM penalty p JOIN loan l ON l.id=p.loan_id JOIN copy c ON c.id=l.copy_id JOIN `member` m ON m.id=p.member_id JOIN membership_plan pl ON pl.id=m.plan_id WHERE p.type='LATE' AND p.amount_cents<>LEAST(TIMESTAMPDIFF(DAY,l.due_at,l.returned_at)*pl.daily_fine_cents, c.replacement_price_cents)"],
            'retour en retard sans pénalité' => ["SELECT COUNT(*) FROM loan l JOIN copy c ON c.id=l.copy_id WHERE l.returned_at>l.due_at AND c.status<>'LOST' AND NOT EXISTS (SELECT 1 FROM penalty p WHERE p.loan_id=l.id)"],
            'adhérente démo bloquée (impayés >= 20 MAD)' => ["SELECT COUNT(*) FROM `member` m JOIN `user` u ON u.id=m.user_id WHERE u.email='adherent@demo.ma' AND (SELECT COALESCE(SUM(amount_cents),0) FROM penalty WHERE member_id=m.id AND paid_at IS NULL)>=2000"],
            'emprunt avant acquisition' => ["SELECT COUNT(*) FROM loan l JOIN copy c ON c.id=l.copy_id WHERE l.loaned_at<c.acquired_at"],
        ];
    }
}
