<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Contributor;
use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Plan;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\EditionRole;
use App\Enum\FineStatus;
use App\Enum\FineType;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Enum\WorkRole;
use App\Enum\WorkType;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;
use Psr\Clock\ClockInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Données de démonstration, 100 % fictives pour les personnes, sans appel réseau.
 * Déterministes (graine fixe) et cohérentes avec les règles métier :
 * un exemplaire n'a jamais deux prêts qui se chevauchent, une file d'attente n'existe
 * que si tous les exemplaires de l'œuvre sont indisponibles, etc.
 */
final class AppFixtures extends Fixture
{
    public const DEMO_PASSWORD = 'demo1234';
    /** Œuvre du scénario de démo « priorité entre sites » (README, docs/DEMO.md). */
    public const DEMO_QUEUE_TITLE = 'Maus — l\'intégrale';
    private const SEED = 2026;
    private const LATE_FINE_CAP_CENTS = 3000;

    private Generator $faker;
    private \DateTimeImmutable $now;
    private ObjectManager $om;
    private string $passwordHash;

    /** @var array{talborjt: Site, hay: Site} */
    private array $sites;
    /** @var array{decouverte: Plan, standard: Plan, famille: Plan} */
    private array $plans;
    /** @var array<string, Contributor> */
    private array $contributors = [];
    /** @var list<Work> */
    private array $works = [];
    /** @var list<Copy> */
    private array $copies = [];
    /** @var list<Member> */
    private array $members = [];
    /** Prêts déjà placés par exemplaire : [[début, fin], …] (pour éviter tout chevauchement). @var array<int, list<array{0: \DateTimeImmutable, 1: \DateTimeImmutable}>> */
    private array $busy = [];
    /** Date à partir de laquelle l'exemplaire est en prêt aujourd'hui. @var array<int, \DateTimeImmutable> */
    private array $currentLoanStart = [];
    /** Prêts en cours par adhérent. @var array<int, int> */
    private array $openLoans = [];
    /** Réservations actives par adhérent. @var array<int, int> */
    private array $activeReservations = [];
    /** Œuvres jamais empruntées (pour la statistique). @var array<int, true> */
    private array $neverBorrowed = [];
    private Work $demoQueueWork;
    /** Qui a l'œuvre en prêt en ce moment. @var array<int, array<int, true>> */
    private array $currentBorrowers = [];
    private int $isbnSequence = 0;
    private int $barcodeSequence = 0;

    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly ClockInterface $clock,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->om = $manager;
        $this->faker = Factory::create('fr_FR');
        $this->faker->seed(self::SEED);
        // Référence FIXE de la journée (aujourd'hui, 0 h) et non l'heure exacte du chargement :
        // avec la graine Faker fixe, deux chargements le même jour donnent exactement les mêmes données
        // (avant, l'heure de chargement changeait le tirage aléatoire — anomalie relevée par Zakaria).
        $this->now = $this->clock->now()->setTimezone(new \DateTimeZone('Africa/Casablanca'))->setTime(0, 0);

        $this->createSitesAndPlans();
        $this->createStaffAccounts();
        $this->createCatalog();
        $this->createMembers();

        $fullyLoanedWorks = $this->createCurrentLoans();
        $this->createPastLoans();
        $this->createDemoScenarios();
        $this->createLostAndDamaged();
        $this->createReservations($fullyLoanedWorks);

        $manager->flush();
    }

    // ------------------------------------------------------------------ référentiels

    private function createSitesAndPlans(): void
    {
        $this->sites = [
            'talborjt' => Site::create('Talborjt', 'Quartier Talborjt, Agadir'),
            'hay' => Site::create('Hay Mohammadi', 'Quartier Hay Mohammadi, Agadir'),
        ];
        // nom, prêts simultanés, durée, prolongations, réservations, prix annuel (centimes)
        $this->plans = [
            'decouverte' => Plan::create('Découverte', 3, 14, 1, 2, 0),
            'standard' => Plan::create('Standard', 6, 21, 1, 4, 10000),
            'famille' => Plan::create('Famille', 12, 28, 2, 8, 20000),
        ];
        array_map($this->om->persist(...), [...array_values($this->sites), ...array_values($this->plans)]);
    }

    private function createStaffAccounts(): void
    {
        // Un seul hachage réutilisé : même mot de passe de démo pour tous les comptes fictifs.
        $probe = User::create('probe@medialien.test', 'x', 'x', []);
        $this->passwordHash = $this->passwordHasher->hashPassword($probe, self::DEMO_PASSWORD);

        $admin = $this->newUser('admin@medialien.test', 'Admin', 'MediaLien', [User::ROLE_ADMIN]);
        $talborjt = $this->newUser('biblio.talborjt@medialien.test', 'Bibliothécaire', 'Talborjt', [User::ROLE_LIBRARIAN]);
        $talborjt->setSite($this->sites['talborjt']);
        $hay = $this->newUser('biblio.hay@medialien.test', 'Bibliothécaire', 'Hay Mohammadi', [User::ROLE_LIBRARIAN]);
        $hay->setSite($this->sites['hay']);
        $admin->setSite($this->sites['talborjt']);
    }

    /** @param list<string> $roles */
    private function newUser(string $email, string $firstName, string $lastName, array $roles): User
    {
        $user = User::create($email, $firstName, $lastName, $roles);
        $user->setPassword($this->passwordHash);
        $this->om->persist($user);

        return $user;
    }

    // ------------------------------------------------------------------ catalogue

    private function createCatalog(): void
    {
        foreach (CatalogData::works() as [$title, $type, $year, $language, $creators, $editions]) {
            $work = Work::create($title, WorkType::from($type));
            $work->setYear($year);
            $work->setOriginalLanguage($language);
            foreach ($creators as [$name, $role]) {
                $work->addContributor($this->contributor($name), WorkRole::from($role));
            }
            $this->om->persist($work);
            $this->works[] = $work;

            foreach ($editions as [$publisher, $editionYear, $editionLanguage, $size, $priceMad, $translator]) {
                $edition = Edition::create($work);
                $edition->setPublisher($publisher);
                $edition->setYear($editionYear);
                $edition->setLanguage($editionLanguage);
                $edition->setReplacementPriceCents($priceMad * 100);
                if (WorkType::Dvd === $work->getType()) {
                    $edition->setDurationMinutes($size);
                } else {
                    $edition->setPageCount($size);
                    $edition->setIsbn($this->nextIsbn());
                }
                if (null !== $translator) {
                    $edition->addContributor($this->contributor($translator), EditionRole::Translator);
                }
                $this->om->persist($edition);

                // 1 à 4 exemplaires par édition, répartis entre les deux sites.
                $count = $this->faker->numberBetween(1, 3) + ($this->faker->boolean(30) ? 1 : 0);
                for ($i = 0; $i < $count; ++$i) {
                    $site = $this->faker->boolean(55) ? $this->sites['talborjt'] : $this->sites['hay'];
                    $copy = Copy::create($edition, sprintf('ML%08d', 10000001 + $this->barcodeSequence++), $site);
                    $this->om->persist($copy);
                    $this->copies[] = $copy;
                }
            }
        }

        // ~15 œuvres ne seront jamais empruntées (statistique « jamais empruntés »).
        foreach ($this->faker->randomElements($this->works, 15) as $work) {
            $this->neverBorrowed[spl_object_id($work)] = true;
        }
        // L'œuvre du scénario de démo est forcément empruntée.
        unset($this->neverBorrowed[spl_object_id($this->workByTitle(self::DEMO_QUEUE_TITLE))]);
    }

    private function contributor(string $name): Contributor
    {
        if (!isset($this->contributors[$name])) {
            $this->contributors[$name] = Contributor::create($name);
            $this->om->persist($this->contributors[$name]);
        }

        return $this->contributors[$name];
    }

    /** ISBN-13 fictif mais valide (préfixe 979-10-99, clé de contrôle calculée). */
    private function nextIsbn(): string
    {
        $base = '9791099'.sprintf('%05d', ++$this->isbnSequence);
        $sum = 0;
        foreach (str_split($base) as $i => $digit) {
            $sum += (int) $digit * (0 === $i % 2 ? 1 : 3);
        }

        return $base.((10 - $sum % 10) % 10);
    }

    // ------------------------------------------------------------------ adhérents

    private function createMembers(): void
    {
        $firstNames = ['Youssef', 'Fatima Zahra', 'Mohamed', 'Khadija', 'Amine', 'Salma', 'Hamza', 'Imane', 'Mehdi', 'Sara',
            'Omar', 'Hajar', 'Ayoub', 'Meryem', 'Anas', 'Nouhaila', 'Achraf', 'Zineb', 'Ilyas', 'Houda', 'Reda', 'Ghita',
            'Soufiane', 'Kenza', 'Adam', 'Rim', 'Yassine', 'Lina', 'Othmane', 'Aya', 'Brahim', 'Malika', 'Hicham', 'Nadia'];
        $lastNames = ['Alaoui', 'Benjelloun', 'El Idrissi', 'Bennani', 'Tazi', 'Berrada', 'Amrani', 'El Fassi', 'Ouazzani',
            'Lahlou', 'Bouzid', 'Naciri', 'Haddad', 'El Mansouri', 'Ait Ali', 'Ouchen', 'Oubella', 'Id Brahim', 'Boutaleb',
            'Zerouali', 'Kettani', 'Sqalli', 'Hajji', 'Belhaj', 'Moussaoui', 'Bakkali', 'Ait Baha', 'Ouardi', 'Amzil', 'Oukhouya'];

        // Comptes de démo nommés (cf. README / INSTALL).
        $this->addMember('adherent@medialien.test', 'Salma', 'Démo', $this->plans['standard'], $this->sites['talborjt'], 200);
        $this->addMember('adherent.bloque@medialien.test', 'Yassine', 'Bloqué', $this->plans['decouverte'], $this->sites['hay'], 150);

        for ($i = 3; $i <= 120; ++$i) {
            $first = $this->faker->randomElement($firstNames);
            $last = $this->faker->randomElement($lastNames);
            $email = sprintf('%s.%s.%d@exemple.test', $this->slug($first), $this->slug($last), $i);
            $plan = $this->faker->randomElement([...array_fill(0, 3, 'decouverte'), ...array_fill(0, 5, 'standard'), ...array_fill(0, 2, 'famille')]);
            $site = $this->faker->boolean(55) ? $this->sites['talborjt'] : $this->sites['hay'];
            // ~12 % d'abonnements expirés.
            $startDaysAgo = $this->faker->boolean(12) ? $this->faker->numberBetween(380, 700) : $this->faker->numberBetween(20, 330);
            $this->addMember($email, $first, $last, $this->plans[$plan], $site, $startDaysAgo);
        }
    }

    private function addMember(string $email, string $first, string $last, Plan $plan, Site $site, int $startDaysAgo): void
    {
        $user = $this->newUser($email, $first, $last, [User::ROLE_MEMBER]);
        $start = $this->now->modify("-{$startDaysAgo} days")->setTime(0, 0);
        // 365 jours exactement (et pas « +1 year », dont la durée varie avec les années bissextiles).
        $member = Member::create($user, sprintf('ML-%05d', \count($this->members) + 1), $site, $plan, $start, $start->modify('+364 days'));
        $this->om->persist($member);
        $this->members[] = $member;
    }

    private function slug(string $text): string
    {
        $ascii = (string) iconv('UTF-8', 'ASCII//TRANSLIT', $text);

        return strtolower((string) preg_replace('/[^A-Za-z]+/', '', $ascii));
    }

    // ------------------------------------------------------------------ prêts

    /**
     * ~80 prêts en cours dont ~15 en retard. Une douzaine d'œuvres ont tous leurs exemplaires
     * empruntés : ce sont elles qui auront une file d'attente.
     *
     * @return list<Work>
     */
    private function createCurrentLoans(): array
    {
        $active = array_values(array_filter($this->members, fn (Member $m): bool => $m->isSubscriptionActiveAt($this->now)));
        $demo = $this->members[0];

        // Scénario de démo écrit à la main (pas tiré au hasard) : tous les exemplaires de Maus sont prêtés.
        $this->demoQueueWork = $this->workByTitle(self::DEMO_QUEUE_TITLE);
        foreach ($this->copiesOf($this->demoQueueWork) as $copy) {
            $this->openLoan($copy, $this->pickBorrower($active, $demo), false, 7);
        }

        // Autres œuvres « en rupture » : tous les exemplaires prêtés.
        $fullyLoaned = [];
        foreach ($this->faker->shuffle($this->works) as $work) {
            $copies = $this->copiesOf($work);
            if ($work === $this->demoQueueWork || \count($fullyLoaned) >= 12 || isset($this->neverBorrowed[spl_object_id($work)]) || \count($copies) > 2) {
                continue;
            }
            foreach ($copies as $copy) {
                $this->openLoan($copy, $this->pickBorrower($active, $demo), false);
            }
            $fullyLoaned[] = $work;
        }

        // Prêts de l'adhérente de démo : 2 dans les temps + 1 en retard de 6 jours.
        // Trois œuvres DIFFÉRENTES (un exemplaire par œuvre), sur le site de l'adhérente.
        $demoCopies = [];
        foreach ($this->availableCopies(fn (Copy $c): bool => $c->getHomeSite() === $demo->getHomeSite()) as $candidate) {
            $demoCopies[spl_object_id($candidate->getWork())] ??= $candidate;
        }
        $demoCopies = array_values($demoCopies);
        $this->openLoan($demoCopies[0], $demo, false, 3);
        $this->openLoan($demoCopies[1], $demo, false, 10);
        $this->openLoan($demoCopies[2], $demo, true, $demo->getPlan()->getLoanDays() + 6);

        $overdue = 0;
        while (array_sum($this->openLoans) < 80) {
            $copy = $this->faker->randomElement($this->availableCopies());
            $isOverdue = $overdue < 15 && $this->faker->boolean(25);
            $overdue += $isOverdue ? 1 : 0;
            $this->openLoan($copy, $this->pickBorrower($active, $demo), $isOverdue);
        }

        return $fullyLoaned;
    }

    /** @param list<Member> $active */
    private function pickBorrower(array $active, Member $exclude): Member
    {
        do {
            $member = $this->faker->randomElement($active);
        } while ($member === $exclude || ($this->openLoans[spl_object_id($member)] ?? 0) >= $member->getPlan()->getMaxLoans());

        return $member;
    }

    private function openLoan(Copy $copy, Member $member, bool $overdue, ?int $daysAgo = null): Loan
    {
        $loanDays = $member->getPlan()->getLoanDays();
        $daysAgo ??= $overdue ? $loanDays + $this->faker->numberBetween(1, 25) : $this->faker->numberBetween(0, $loanDays - 1);
        $loanedAt = $this->notAfterNow($this->now->modify("-{$daysAgo} days")->setTime($this->faker->numberBetween(9, 18), $this->faker->numberBetween(0, 59)));

        $loan = Loan::create($copy, $member, $copy->getCurrentSite(), $loanedAt, $loanedAt->modify("+{$loanDays} days"));
        $copy->setStatus(CopyStatus::OnLoan);
        $this->om->persist($loan);

        $this->currentLoanStart[spl_object_id($copy)] = $loanedAt;
        $this->openLoans[spl_object_id($member)] = ($this->openLoans[spl_object_id($member)] ?? 0) + 1;
        $this->currentBorrowers[spl_object_id($copy->getWork())][spl_object_id($member)] = true;

        return $loan;
    }

    /** ~600 prêts rendus sur les 12 derniers mois, dont ~30 % en retard (avec pénalité). */
    private function createPastLoans(): void
    {
        $borrowable = array_values(array_filter($this->copies, fn (Copy $c): bool => !isset($this->neverBorrowed[spl_object_id($c->getWork())])));
        // Quelques œuvres très demandées : base du « top 10 ».
        $popular = array_slice($this->faker->shuffle($borrowable), 0, 40);

        $created = 0;
        for ($attempt = 0; $created < 600 && $attempt < 20000; ++$attempt) {
            $copy = $this->faker->boolean(45) ? $this->faker->randomElement($popular) : $this->faker->randomElement($borrowable);
            // Les deux adhérents de démo ont un historique écrit à la main (createDemoScenarios).
            $member = $this->faker->randomElement(\array_slice($this->members, 2));
            $loanDays = $member->getPlan()->getLoanDays();
            $late = $this->faker->boolean(30);
            $duration = $late ? $loanDays + $this->faker->numberBetween(1, 25) : $this->faker->numberBetween(3, $loanDays);

            $windowStart = max($member->getSubscriptionStart(), $this->now->modify('-365 days'));
            $windowEnd = min($member->getSubscriptionEnd(), $this->now->modify('-2 days'))->modify("-{$duration} days");
            if ($windowEnd <= $windowStart) {
                continue;
            }
            // On tire un NOMBRE DE JOURS (et pas un timestamp) : la largeur de la fenêtre en secondes varie
            // d'une heure selon qu'elle contient ou non le changement d'heure du Ramadan (Africa/Casablanca),
            // ce qui changeait tout le tirage aléatoire d'un jour à l'autre (relevé par la CI le 02/12).
            $loanedAt = $windowStart
                ->modify('+'.$this->faker->numberBetween(0, self::daysBetween($windowStart, $windowEnd)).' days')
                ->setTime($this->faker->numberBetween(9, 18), $this->faker->numberBetween(0, 59));

            $returnSite = $this->faker->boolean(15) ? $this->otherSite($copy->getHomeSite()) : $copy->getHomeSite();
            if (null !== $this->pastLoan($copy, $member, $loanedAt, $duration, $returnSite)) {
                ++$created;
            }
        }
    }

    /**
     * Crée un prêt rendu si l'exemplaire est libre sur la période. Gère la pénalité de retard
     * et, si le retour s'est fait sur l'autre site, le transfert de retour (déjà reçu).
     */
    private function pastLoan(
        Copy $copy,
        Member $member,
        \DateTimeImmutable $loanedAt,
        int $duration,
        Site $returnSite,
        ?FineStatus $forceFineStatus = null,
        bool $returnTransferArrived = true,
    ): ?Loan {
        $returnedAt = $loanedAt->modify("+{$duration} days");
        $limit = $this->currentLoanStart[spl_object_id($copy)] ?? $this->now;
        // 3 jours de marge (le temps qu'un transfert de retour arrive), sauf si l'exemplaire est encore en route.
        $margin = $returnTransferArrived ? '+3 days' : '+0 days';
        if ($returnedAt->modify($margin) >= $limit) {
            return null;
        }
        foreach ($this->busy[spl_object_id($copy)] ?? [] as [$start, $end]) {
            if ($loanedAt <= $end->modify('+3 days') && $returnedAt->modify('+3 days') >= $start) {
                return null;
            }
        }
        $this->busy[spl_object_id($copy)][] = [$loanedAt, $returnedAt];

        $loanDays = $member->getPlan()->getLoanDays();
        $loan = Loan::create($copy, $member, $copy->getHomeSite(), $loanedAt, $loanedAt->modify("+{$loanDays} days"));
        $loan->close($returnedAt, $returnSite);
        $this->om->persist($loan);

        $daysLate = $loan->daysLateAt($returnedAt);
        if ($daysLate > 0) {
            $fine = Fine::create($member, $loan, FineType::Late, min($daysLate * $member->getPlan()->getDailyFineCents(), self::LATE_FINE_CAP_CENTS), $returnedAt);
            $status = $forceFineStatus ?? $this->randomSettledStatus($returnedAt);
            if (FineStatus::Unpaid !== $status) {
                $fine->settle($status, min($this->now, $returnedAt->modify('+'.$this->faker->numberBetween(0, 20).' days')));
            }
            $this->om->persist($fine);
        }

        if ($returnSite !== $copy->getHomeSite()) {
            $transfer = Transfer::create($copy, $returnSite, $copy->getHomeSite(), TransferReason::ReturnToHome, $returnedAt);
            if ($returnTransferArrived) {
                $transfer->markReceived($returnedAt->modify('+2 days'));
            } else {
                // Encore en route : l'exemplaire est physiquement sur le site du retour.
                $copy->setStatus(CopyStatus::InTransit);
                $copy->setCurrentSite($returnSite);
                $this->currentLoanStart[spl_object_id($copy)] = $this->now;
            }
            $this->om->persist($transfer);
        }

        return $loan;
    }

    private function randomSettledStatus(\DateTimeImmutable $createdAt): FineStatus
    {
        $old = $createdAt < $this->now->modify('-30 days');
        $roll = $this->faker->numberBetween(1, 100);

        return match (true) {
            $old && $roll <= 85, !$old && $roll <= 50 => FineStatus::Paid,
            $old && $roll <= 90 => FineStatus::Waived,
            default => FineStatus::Unpaid,
        };
    }

    // ------------------------------------------------------------------ scénarios de démo

    private function createDemoScenarios(): void
    {
        $demo = $this->members[0];
        $blocked = $this->members[1];

        // Salma (démo) : un ancien retard avec une petite amende impayée (8 MAD, < seuil de 50 MAD).
        $this->pastLoanOnFreeCopy($demo, 40, $demo->getPlan()->getLoanDays() + 4, FineStatus::Unpaid);

        // Yassine (bloqué) : deux gros retards impayés → 30 + 24 = 54 MAD > 50 MAD, il ne peut plus emprunter.
        $this->pastLoanOnFreeCopy($blocked, 80, $blocked->getPlan()->getLoanDays() + 20, FineStatus::Unpaid);
        $this->pastLoanOnFreeCopy($blocked, 50, $blocked->getPlan()->getLoanDays() + 12, FineStatus::Unpaid);

        // Salma a aussi un historique sans retard.
        foreach ([90, 150, 220, 300] as $daysAgo) {
            $this->pastLoanOnFreeCopy($demo, $daysAgo, 12, FineStatus::Paid);
        }

        // Trois retours d'hier faits sur l'autre site : exemplaires en route vers leur site d'origine.
        $done = 0;
        foreach ($this->faker->shuffle($this->availableCopies()) as $copy) {
            $member = $this->faker->randomElement(\array_slice($this->members, 2));
            $loan = $this->pastLoan($copy, $member, $this->now->modify('-9 days')->setTime(10, 0), 8, $this->otherSite($copy->getHomeSite()), null, false);
            if (null !== $loan && ++$done >= 3) {
                break;
            }
        }
    }

    private function pastLoanOnFreeCopy(Member $member, int $daysAgo, int $duration, FineStatus $fineStatus): void
    {
        foreach ($this->faker->shuffle($this->availableCopies()) as $copy) {
            $loanedAt = $this->now->modify("-{$daysAgo} days")->setTime(11, 0);
            if (null !== $this->pastLoan($copy, $member, $loanedAt, $duration, $copy->getHomeSite(), $fineStatus)) {
                return;
            }
        }
    }

    /** 3 exemplaires perdus et 2 abîmés, déclarés au retour de leur dernier prêt. */
    private function createLostAndDamaged(): void
    {
        $cases = [[FineType::Lost, null], [FineType::Lost, null], [FineType::Lost, null], [FineType::Damaged, 2000], [FineType::Damaged, 5000]];
        foreach ($this->faker->shuffle($this->availableCopies()) as $copy) {
            if ([] === $cases) {
                return;
            }
            // Le prêt déclaré perdu/abîmé est forcément le DERNIER de l'exemplaire.
            $lastEnd = max([$this->now->modify('-120 days'), ...array_column($this->busy[spl_object_id($copy)] ?? [], 1)]);
            $loanedAt = $lastEnd->modify('+5 days');
            if ($loanedAt > $this->now->modify('-15 days')) {
                continue;
            }
            $member = $this->faker->randomElement(\array_slice($this->members, 2));
            $loan = $this->pastLoan($copy, $member, $loanedAt, 10, $copy->getHomeSite());
            if (null === $loan) {
                continue;
            }
            [$type, $amount] = array_shift($cases);
            $copy->setStatus(FineType::Lost === $type ? CopyStatus::Lost : CopyStatus::Damaged);
            $fine = Fine::create($member, $loan, $type, $amount ?? $copy->getEdition()->getReplacementPriceCents(), $loan->getReturnedAt() ?? $this->now);
            $this->om->persist($fine);
            // Plus aucun prêt après la déclaration.
            $this->currentLoanStart[spl_object_id($copy)] = $loan->getReturnedAt() ?? $this->now;
        }
    }

    // ------------------------------------------------------------------ réservations

    /** @param list<Work> $fullyLoanedWorks */
    private function createReservations(array $fullyLoanedWorks): void
    {
        $active = array_values(array_filter($this->members, fn (Member $m): bool => $m->isSubscriptionActiveAt($this->now)));
        $demo = $this->members[0];

        // 0) Scénario de démo « priorité entre sites » (docs, README) — écrit à la main :
        //    1er de la file de Maus : un adhérent qui retire à HAY MOHAMMADI (réservé il y a 10 jours) ;
        //    2e : Salma (démo), qui retire à TALBORJT (il y a 9 jours).
        //    Maus rendu à Talborjt → il doit partir à Hay pour le 1er ; Salma reste 2e.
        $hayReaders = array_values(array_filter($active, fn (Member $m): bool => $m->getHomeSite() === $this->sites['hay']));
        $first = $this->pickReserver($hayReaders, $this->demoQueueWork, [], $demo)
            ?? throw new \LogicException('Aucun adhérent de Hay Mohammadi disponible pour le scénario de démo.');
        $this->reserve($this->demoQueueWork, $first, $this->sites['hay'], $this->now->modify('-10 days')->setTime(18, 0));
        $this->reserve($this->demoQueueWork, $demo, $this->sites['talborjt'], $this->now->modify('-9 days')->setTime(10, 0));

        // 1) Files d'attente sur les autres œuvres en rupture (FIFO, commune aux deux sites).
        foreach ($fullyLoanedWorks as $work) {
            $queueLength = $this->faker->numberBetween(1, 3);
            $createdAt = $this->now->modify('-'.$this->faker->numberBetween(8, 14).' days');
            $queued = [];
            for ($rank = 1; $rank <= $queueLength; ++$rank) {
                $member = $this->pickReserver($active, $work, $queued, $demo);
                if (null === $member) {
                    break;
                }
                $createdAt = $createdAt->modify('+'.$this->faker->numberBetween(1, 48).' hours');
                $this->reserve($work, $member, $member->getHomeSite(), min($createdAt, $this->now->modify('-1 hour')));
                $queued[] = $member;
            }
        }

        // 2) Réservations prêtes : exemplaire mis de côté sur le site de retrait (5 jours).
        //    La dernière a dépassé sa date limite : à traiter par app:reservations:expire.
        $ready = 0;
        foreach ($this->faker->shuffle($this->availableCopies()) as $copy) {
            if ($ready >= 8) {
                break;
            }
            $member = $this->pickReserver($active, $copy->getWork(), [], $demo);
            if (null === $member || $this->hasActiveReservation($member, $copy->getWork())) {
                continue;
            }
            $readyDaysAgo = 7 === $ready ? 7 : $this->faker->numberBetween(0, 4);
            $reservation = $this->reserve($copy->getWork(), $member, $copy->getCurrentSite(), $this->now->modify('-'.($readyDaysAgo + 6).' days'));
            $reservation->markReady($copy, $this->notAfterNow($this->now->modify("-{$readyDaysAgo} days")->setTime(10, 0)));
            $copy->setStatus(CopyStatus::OnHold);
            ++$ready;
        }

        // 3) Réservations servies par transfert : seul l'autre site a un exemplaire disponible.
        $transits = 0;
        foreach ($this->faker->shuffle($this->availableCopies()) as $copy) {
            if ($transits >= 3) {
                break;
            }
            $pickupSite = $this->otherSite($copy->getCurrentSite());
            if ([] !== $this->availableCopies(fn (Copy $c): bool => $c->getWork() === $copy->getWork() && $c->getCurrentSite() === $pickupSite)) {
                continue;
            }
            $candidates = array_values(array_filter($active, fn (Member $m): bool => $m->getHomeSite() === $pickupSite));
            $member = $this->pickReserver($candidates, $copy->getWork(), [], $demo);
            if (null === $member) {
                continue;
            }
            $reservation = $this->reserve($copy->getWork(), $member, $pickupSite, $this->now->modify('-1 day')->setTime(15, 0));
            $reservation->assignCopy($copy);
            $copy->setStatus(CopyStatus::InTransit);
            $this->om->persist(Transfer::create($copy, $copy->getCurrentSite(), $pickupSite, TransferReason::Reservation, $this->now->modify('-1 day')->setTime(16, 0), $reservation));
            ++$transits;
        }

        // 4) Historique : réservations honorées, annulées ou expirées.
        $borrowedWorks = array_values(array_filter($this->works, fn (Work $w): bool => !isset($this->neverBorrowed[spl_object_id($w)])));
        for ($i = 0; $i < 25; ++$i) {
            $member = $this->faker->randomElement(\array_slice($this->members, 2));
            $createdAt = $this->now->modify('-'.$this->faker->numberBetween(30, 300).' days');
            $reservation = Reservation::create($this->faker->randomElement($borrowedWorks), $member, $member->getHomeSite(), $createdAt);
            $status = $this->faker->randomElement([ReservationStatus::Fulfilled, ReservationStatus::Fulfilled, ReservationStatus::Fulfilled, ReservationStatus::Cancelled, ReservationStatus::Expired]);
            $reservation->close($status, $createdAt->modify('+'.$this->faker->numberBetween(3, 20).' days'));
            $this->om->persist($reservation);
        }
    }

    /**
     * Adhérent actif pouvant encore réserver cette œuvre (quota, pas de doublon, pas emprunteur).
     *
     * @param list<Member> $candidates
     * @param list<Member> $exclude
     */
    private function pickReserver(array $candidates, Work $work, array $exclude, Member $demo): ?Member
    {
        foreach ($this->faker->shuffle($candidates) as $member) {
            if ($member === $demo || \in_array($member, $exclude, true)) {
                continue;
            }
            if (($this->activeReservations[spl_object_id($member)] ?? 0) < $member->getPlan()->getMaxReservations()
                && !$this->hasActiveReservation($member, $work)
                && !isset($this->currentBorrowers[spl_object_id($work)][spl_object_id($member)])) { // on ne réserve pas ce qu'on a en main
                return $member;
            }
        }

        return null;
    }

    /** @var array<string, true> */
    private array $reservedPairs = [];

    private function hasActiveReservation(Member $member, Work $work): bool
    {
        return isset($this->reservedPairs[spl_object_id($member).'-'.spl_object_id($work)]);
    }

    private function reserve(Work $work, Member $member, Site $pickupSite, \DateTimeImmutable $createdAt): Reservation
    {
        $reservation = Reservation::create($work, $member, $pickupSite, $createdAt);
        $this->om->persist($reservation);
        $this->reservedPairs[spl_object_id($member).'-'.spl_object_id($work)] = true;
        $this->activeReservations[spl_object_id($member)] = ($this->activeReservations[spl_object_id($member)] ?? 0) + 1;

        return $reservation;
    }

    // ------------------------------------------------------------------ utilitaires

    private function workByTitle(string $title): Work
    {
        foreach ($this->works as $work) {
            if ($work->getTitle() === $title) {
                return $work;
            }
        }

        throw new \LogicException(sprintf('Œuvre « %s » absente du catalogue de démo.', $title));
    }

    /** @return list<Copy> */
    private function copiesOf(Work $work): array
    {
        return array_values(array_filter($this->copies, static fn (Copy $c): bool => $c->getWork() === $work));
    }

    /**
     * Exemplaires disponibles, hors œuvres « jamais empruntées ».
     *
     * @param (callable(Copy): bool)|null $filter
     *
     * @return list<Copy>
     */
    private function availableCopies(?callable $filter = null): array
    {
        return array_values(array_filter($this->copies, fn (Copy $c): bool => CopyStatus::Available === $c->getStatus()
            && !isset($this->neverBorrowed[spl_object_id($c->getWork())])
            && (null === $filter || $filter($c))));
    }

    /** Une heure tirée au hasard « aujourd'hui » ne doit jamais tomber après maintenant (bug repéré par les stats). */
    private function notAfterNow(\DateTimeImmutable $date): \DateTimeImmutable
    {
        return $date > $this->now ? $this->now->modify('-'.$this->faker->numberBetween(5, 120).' minutes') : $date;
    }

    /** Nombre de jours calendaires entre deux dates (comparaison des dates seules, en UTC : insensible aux changements d'heure). */
    private static function daysBetween(\DateTimeImmutable $from, \DateTimeImmutable $to): int
    {
        $utc = new \DateTimeZone('UTC');

        return (int) (new \DateTimeImmutable($from->format('Y-m-d'), $utc))->diff(new \DateTimeImmutable($to->format('Y-m-d'), $utc))->days;
    }

    private function otherSite(Site $site): Site
    {
        return $site === $this->sites['talborjt'] ? $this->sites['hay'] : $this->sites['talborjt'];
    }
}
