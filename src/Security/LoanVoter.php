<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Un adhérent ne voit et n'agit que sur SES prêts et SES réservations.
 * Un bibliothécaire (ou un administrateur) peut tout voir et tout traiter.
 *
 * @extends Voter<string, Loan|Reservation>
 */
final class LoanVoter extends Voter
{
    public const VIEW = 'LOAN_VIEW';
    public const RENEW = 'LOAN_RENEW';
    public const CANCEL_RESERVATION = 'RESERVATION_CANCEL';

    public function __construct(private readonly AccessDecisionManagerInterface $accessDecisionManager)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::VIEW => $subject instanceof Loan || $subject instanceof Reservation,
            self::RENEW => $subject instanceof Loan,
            self::CANCEL_RESERVATION => $subject instanceof Reservation,
            default => false,
        };
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }
        if ($this->accessDecisionManager->decide($token, [User::ROLE_LIBRARIAN])) {
            return true;
        }

        return $subject->getMember()->getUser() === $user;
    }
}
