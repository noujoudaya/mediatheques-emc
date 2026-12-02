<?php

namespace App\Service;

use App\Exception\BusinessRuleException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Exécute une opération métier dans UNE transaction (flush + commit, ou rollback).
 *
 * Différence avec EntityManager::wrapInTransaction() : sur une BusinessRuleException,
 * l'EntityManager reste ouvert (Doctrine le ferme sur toute exception). C'est sûr ici,
 * car les services vérifient toutes les règles AVANT de modifier la moindre entité.
 * Toute autre erreur (base de données...) ferme l'EntityManager, comme Doctrine.
 */
final class Transaction
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public function run(callable $operation): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $result = $operation();
            $this->em->flush();
            $connection->commit();

            return $result;
        } catch (BusinessRuleException $e) {
            $connection->rollBack(); // libère aussi les verrous FOR UPDATE

            throw $e;
        } catch (\Throwable $e) {
            $connection->rollBack();
            $this->em->close();

            throw $e;
        }
    }
}
