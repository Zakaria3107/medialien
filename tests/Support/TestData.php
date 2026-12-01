<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Plan;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\FineType;
use App\Enum\WorkType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Construit en quelques lignes le décor d'un test : sites, formules, adhérents, œuvres, exemplaires.
 * Les objets sont persistés et flushés : la base de test est remise à zéro après chaque test (DAMA).
 */
final class TestData
{
    public readonly Site $talborjt;
    public readonly Site $hay;
    public readonly Plan $decouverte;
    public readonly Plan $standard;
    public readonly Plan $famille;
    private int $sequence = 0;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly \DateTimeImmutable $now,
    ) {
        $this->talborjt = $this->persist(Site::create('Talborjt', 'Agadir'));
        $this->hay = $this->persist(Site::create('Hay Mohammadi', 'Agadir'));
        // Valeurs du cahier des charges : prêts, jours, prolongations, réservations, prix.
        $this->decouverte = $this->persist(Plan::create('Découverte', 3, 14, 1, 2, 0));
        $this->standard = $this->persist(Plan::create('Standard', 6, 21, 1, 4, 10000));
        $this->famille = $this->persist(Plan::create('Famille', 12, 28, 2, 8, 20000));
        $this->em->flush();
    }

    /** Adhérent avec un abonnement valide (par défaut : du 1er janvier au 31 décembre de l'année en cours). */
    public function member(string $firstName, ?Plan $plan = null, ?Site $homeSite = null, ?\DateTimeImmutable $end = null): Member
    {
        $n = ++$this->sequence;
        $user = User::create(sprintf('%s.%d@test.test', strtolower($firstName), $n), $firstName, 'Test', [User::ROLE_MEMBER]);
        $user->setPassword('not-used');
        $this->persist($user);

        $start = $this->now->modify('-6 months')->setTime(0, 0);
        $member = Member::create($user, sprintf('T-%05d', $n), $homeSite ?? $this->talborjt, $plan ?? $this->standard, $start, $end ?? $this->now->modify('+6 months')->setTime(0, 0));
        $this->persist($member);
        $this->em->flush();

        return $member;
    }

    /**
     * Une œuvre avec une édition et un exemplaire par site listé.
     *
     * @param list<Site> $copySites
     *
     * @return array{0: Work, 1: list<Copy>}
     */
    public function workWithCopies(string $title, array $copySites, int $replacementPriceCents = 8000): array
    {
        $work = $this->persist(Work::create($title, WorkType::Book));
        $edition = $this->persist(Edition::create($work));
        $edition->setReplacementPriceCents($replacementPriceCents);
        $copies = [];
        foreach ($copySites as $site) {
            $copies[] = $this->persist(Copy::create($edition, sprintf('TEST%06d', ++$this->sequence), $site));
        }
        $this->em->flush();

        return [$work, $copies];
    }

    /** Prêt en cours créé directement (sans passer par les règles), pour préparer un scénario. */
    public function openLoan(Copy $copy, Member $member, \DateTimeImmutable $loanedAt): Loan
    {
        $days = $member->getPlan()->getLoanDays();
        $loan = $this->persist(Loan::create($copy, $member, $copy->getCurrentSite(), $loanedAt, $loanedAt->modify("+{$days} days")));
        $copy->setStatus(CopyStatus::OnLoan);
        $this->em->flush();

        return $loan;
    }

    /** Prêt déjà rendu, à des dates données (pour l'historique et les statistiques). */
    public function pastLoan(Copy $copy, Member $member, \DateTimeImmutable $loanedAt, \DateTimeImmutable $returnedAt): Loan
    {
        $days = $member->getPlan()->getLoanDays();
        $loan = $this->persist(Loan::create($copy, $member, $copy->getHomeSite(), $loanedAt, $loanedAt->modify("+{$days} days")));
        $loan->close($returnedAt, $copy->getHomeSite());
        $this->em->flush();

        return $loan;
    }

    /** Une œuvre d'un type donné (BD, DVD…) avec un exemplaire par site listé. @param list<Site> $copySites @return array{0: Work, 1: list<Copy>} */
    public function typedWorkWithCopies(string $title, WorkType $type, array $copySites): array
    {
        [$work, $copies] = $this->workWithCopies($title, $copySites);
        $work->setType($type);
        $this->em->flush();

        return [$work, $copies];
    }

    public function unpaidFine(Member $member, int $amountCents): Fine
    {
        $fine = $this->persist(Fine::create($member, null, FineType::Late, $amountCents, $this->now));
        $this->em->flush();

        return $fine;
    }

    /** Réservation en attente créée directement, à une date donnée (pour maîtriser l'ordre de la file). */
    public function waitingReservation(Work $work, Member $member, Site $pickupSite, \DateTimeImmutable $createdAt): Reservation
    {
        $reservation = $this->persist(Reservation::create($work, $member, $pickupSite, $createdAt));
        $this->em->flush();

        return $reservation;
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    private function persist(object $entity): object
    {
        $this->em->persist($entity);

        return $entity;
    }
}
