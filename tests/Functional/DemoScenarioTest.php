<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\DataFixtures\AppFixtures;
use App\Repository\UserRepository;
use Doctrine\Common\DataFixtures\Executor\ORMExecutor;
use Doctrine\Common\DataFixtures\Purger\ORMPurger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Rejoue docs/DEMO.md §2 sur les VRAIES données de démo (chargées dans la base de test, annulées après),
 * sans jamais toucher la base de démonstration.
 */
final class DemoScenarioTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        (new ORMExecutor($em, new ORMPurger($em)))->execute([self::getContainer()->get(AppFixtures::class)]);
    }

    public function testDeskTalborjtFollowsTheDemoScenario(): void
    {
        $this->login('biblio.talborjt@medialien.test');
        $crawler = $this->client->request('GET', '/guichet');
        $outgoingBefore = $crawler->filter('#outgoing tbody tr')->each(static fn ($tr): string => trim($tr->text()));

        $this->client->submit($crawler->selectButton('Enregistrer le retour')->form(['barcode' => 'ML10000348']));
        $crawler = $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-primary', 'À envoyer à Hay Mohammadi : réservé par Kenza Sqalli');
        $outgoingAfter = $crawler->filter('#outgoing tbody tr')->each(static fn ($tr): string => trim($tr->text()));
        self::assertStringContainsString('ML10000348', implode(' | ', $outgoingAfter),
            "Maus doit être « À envoyer ». Avant : ".implode(' | ', $outgoingBefore).' — Après : '.implode(' | ', $outgoingAfter));

        // Étapes 2.3 à 2.5 de DEMO.md : Maus doit rester « À envoyer » à chaque affichage.
        $steps = [
            ['Enregistrer le retour', ['barcode' => 'ML10000010']],
            ['Enregistrer le prêt', ['card' => 'ML-00002', 'barcode' => 'ML10000010']],
            ['Enregistrer le prêt', ['card' => 'ML-00001', 'barcode' => 'ML10000010']],
        ];
        foreach ($steps as [$button, $fields]) {
            $this->client->submit($crawler->selectButton($button)->form($fields));
            $crawler = $this->client->followRedirect();
            self::assertSelectorTextContains('#outgoing', 'ML10000348', 'Après « '.$button.' » '.json_encode($fields));
        }
        // La liste « À envoyer » montre le plus récent EN PREMIER : l'exemplaire qu'on vient de rendre est en haut.
        self::assertStringContainsString('ML10000348', $crawler->filter('#outgoing tbody tr')->first()->text());
    }

    /**
     * Relevé par Zakaria (checkpoint 5) : le bandeau « réservation expirée » de Brahim disparaissait dès la
     * consigne suivante (message flash à usage unique). Il doit rester visible au guichet pendant la journée.
     */
    public function testExpiredHoldStaysVisibleAfterTheNextDeskAction(): void
    {
        $this->login('biblio.hay@medialien.test');
        $crawler = $this->client->request('GET', '/guichet'); // ouverture : la mise de côté de Kenza Tazi expire
        self::assertSelectorTextContains('#expired-today', 'Vol de nuit');

        // Une autre opération au guichet (ici un prêt refusé) : l'encart doit rester affiché.
        $this->client->submit($crawler->selectButton('Enregistrer le prêt')->form(['card' => 'ML-00002', 'barcode' => 'ML10000010']));
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'Prêt refusé');
        self::assertSelectorTextContains('#expired-today', 'Vol de nuit');
        self::assertSelectorTextContains('#expired-today', 'Kenza Tazi');
    }

    private function login(string $email): void
    {
        $user = self::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]);
        self::assertNotNull($user);
        $this->client->loginUser($user);
    }
}
