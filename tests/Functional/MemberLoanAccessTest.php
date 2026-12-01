<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Loan;
use App\Entity\User;
use App\Tests\Support\TestData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Contrôle d'accès par LoanVoter : un adhérent ne voit que ses propres prêts. */
final class MemberLoanAccessTest extends WebTestCase
{
    private KernelBrowser $client;
    private TestData $data;
    private Loan $salmaLoan;
    private Loan $omarLoan;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->data = new TestData($em, new \DateTimeImmutable());

        [, [$copy1, $copy2]] = $this->data->workWithCopies('Le Pain nu', [$this->data->talborjt, $this->data->talborjt]);
        $this->salmaLoan = $this->data->openLoan($copy1, $this->data->member('Salma'), new \DateTimeImmutable('-2 days'));
        $this->omarLoan = $this->data->openLoan($copy2, $this->data->member('Omar'), new \DateTimeImmutable('-2 days'));
    }

    public function testMemberCanSeeTheirOwnLoan(): void
    {
        $this->client->loginUser($this->salmaLoan->getMember()->getUser());
        $this->client->request('GET', '/mon-espace/prets/'.$this->salmaLoan->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Le Pain nu');
    }

    public function testMemberCannotSeeAnotherMembersLoan(): void
    {
        $this->client->loginUser($this->salmaLoan->getMember()->getUser());
        $this->client->request('GET', '/mon-espace/prets/'.$this->omarLoan->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnonymousVisitorIsSentToTheLoginPage(): void
    {
        $this->client->request('GET', '/mon-espace/prets/'.$this->omarLoan->getId());

        self::assertResponseRedirects('/login');
    }

    public function testMemberAreaIsReservedToMembersEvenForLibrarians(): void
    {
        $librarian = User::create('biblio@test.test', 'Biblio', 'Test', [User::ROLE_LIBRARIAN]);
        $librarian->setPassword('not-used');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($librarian);
        $em->flush();

        $this->client->loginUser($librarian);
        $this->client->request('GET', '/mon-espace/prets/'.$this->omarLoan->getId());

        // /mon-espace est réservé aux adhérents par access_control, même pour un bibliothécaire :
        // il consulte les prêts depuis le back-office ou le guichet.
        self::assertResponseStatusCodeSame(403);
    }
}
