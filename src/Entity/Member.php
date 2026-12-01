<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MemberRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Adhérent : la fiche « bibliothèque » d'un compte utilisateur
 * (numéro de carte, site de rattachement, formule et dates d'abonnement).
 */
#[ORM\Entity(repositoryClass: MemberRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_member_card', columns: ['card_number'])]
#[UniqueEntity('cardNumber')]
#[UniqueEntity('user')]
class Member
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true)]
    #[Assert\NotNull]
    private User $user;

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    private string $cardNumber = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private Site $homeSite;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    private Plan $plan;

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull]
    private \DateTimeImmutable $subscriptionStart;

    #[ORM\Column(type: 'date_immutable')]
    #[Assert\NotNull]
    #[Assert\GreaterThan(propertyPath: 'subscriptionStart')]
    private \DateTimeImmutable $subscriptionEnd;

    public static function create(
        User $user,
        string $cardNumber,
        Site $homeSite,
        Plan $plan,
        \DateTimeImmutable $subscriptionStart,
        \DateTimeImmutable $subscriptionEnd,
    ): self {
        $member = new self();
        $member->user = $user;
        $member->cardNumber = $cardNumber;
        $member->homeSite = $homeSite;
        $member->plan = $plan;
        $member->subscriptionStart = $subscriptionStart;
        $member->subscriptionEnd = $subscriptionEnd;

        return $member;
    }

    /** Abonnement valide à la date donnée (le dernier jour inclus). */
    public function isSubscriptionActiveAt(\DateTimeImmutable $now): bool
    {
        $day = $now->setTime(0, 0);

        return $day >= $this->subscriptionStart->setTime(0, 0) && $day <= $this->subscriptionEnd->setTime(0, 0);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): void
    {
        $this->user = $user;
    }

    public function getCardNumber(): string
    {
        return $this->cardNumber;
    }

    public function setCardNumber(string $cardNumber): void
    {
        $this->cardNumber = $cardNumber;
    }

    public function getHomeSite(): Site
    {
        return $this->homeSite;
    }

    public function setHomeSite(Site $homeSite): void
    {
        $this->homeSite = $homeSite;
    }

    public function getPlan(): Plan
    {
        return $this->plan;
    }

    public function setPlan(Plan $plan): void
    {
        $this->plan = $plan;
    }

    public function getSubscriptionStart(): \DateTimeImmutable
    {
        return $this->subscriptionStart;
    }

    public function setSubscriptionStart(\DateTimeImmutable $subscriptionStart): void
    {
        $this->subscriptionStart = $subscriptionStart;
    }

    public function getSubscriptionEnd(): \DateTimeImmutable
    {
        return $this->subscriptionEnd;
    }

    public function setSubscriptionEnd(\DateTimeImmutable $subscriptionEnd): void
    {
        $this->subscriptionEnd = $subscriptionEnd;
    }

    public function getFullName(): string
    {
        return $this->user->getFullName();
    }

    public function __toString(): string
    {
        return $this->cardNumber.' — '.$this->user->getFullName();
    }
}
