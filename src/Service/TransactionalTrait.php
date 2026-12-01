<?php

declare(strict_types=1);

namespace App\Service;

use App\Exception\BusinessRuleException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Exécute une opération métier dans une transaction SQL.
 *
 * Pourquoi pas EntityManager::wrapInTransaction() ? Il FERME l'EntityManager à la moindre exception,
 * y compris un simple refus métier (« quota atteint ») : la suite de la requête HTTP ne pourrait
 * plus rien lire ni écrire. Ici, un refus métier annule la transaction sans fermer l'EntityManager.
 * Convention : dans chaque service, toutes les vérifications ont lieu AVANT la moindre modification.
 *
 * @property EntityManagerInterface $em
 */
trait TransactionalTrait
{
    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    private function transactional(callable $operation): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $result = $operation();
            $this->em->flush();
            $connection->commit();

            return $result;
        } catch (BusinessRuleException $refusal) {
            $connection->rollBack();
            throw $refusal;
        } catch (\Throwable $error) {
            $connection->rollBack();
            $this->em->close();
            throw $error;
        }
    }
}
