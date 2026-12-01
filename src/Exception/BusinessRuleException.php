<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Une règle métier refuse l'opération (quota atteint, abonnement expiré…).
 * Le message est en français et s'affiche tel quel au guichet ou à l'adhérent.
 */
final class BusinessRuleException extends \DomainException
{
}
