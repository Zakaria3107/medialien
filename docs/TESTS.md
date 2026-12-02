# Tests — chaque règle métier est prouvée par un test

```
docker compose exec php bin/phpunit   # attendu : OK (108 tests, 361 assertions)
```

**108 tests, 361 assertions, environ 50 s** (dont plusieurs rechargements complets des données de démo). Aucun appel réseau : Open Library est simulé (`MockHttpClient`). Base MySQL de test réelle (`medialien_test`), remise à zéro après chaque test (DAMA : transaction annulée). Le temps est simulé (`MockClock`) : « aujourd'hui » vaut le 01/12/2026 à 10 h, et on avance de N jours pour tester retards et expirations.

## Règle → test

| Règle (cahier des charges / DECISIONS) | Test(s) — `tests/` |
|---|---|
| **Prêt** : durée selon la formule (`dueAt = maintenant + loanDays`) | `Service/LoanCheckoutTest::testDueDateFollowsThePlanLoanDays` |
| Prêt refusé si quota de la formule atteint | `LoanCheckoutTest::testRefusedWhenPlanQuotaIsReached` |
| Prêt refusé si abonnement expiré (dernier jour encore valide) | `testRefusedWhenSubscriptionHasExpired`, `testSubscriptionIsStillValidOnItsLastDay` |
| Prêt refusé si impayés **> 50 MAD** (50 MAD pile : autorisé) | `testRefusedWhenUnpaidFinesExceed50Mad`, `testExactly50MadOfUnpaidFinesDoesNotBlock` |
| Prêt refusé si exemplaire indisponible ou sur l'autre site | `testRefusedWhenCopyIsAlreadyOnLoan`, `testRefusedWhenCopyIsAtTheOtherSite` |
| Exemplaire mis de côté : seul le réservant peut l'emprunter, la réservation est honorée | `testCopyOnHoldCanOnlyBeBorrowedByTheMemberItIsHeldFor` |
| **Concurrence** : deux guichets, même exemplaire, même instant → un seul prêt | `Concurrency/ConcurrentCheckoutTest` (2 processus parallèles) |
| **Retour** à l'heure : pas d'amende, retour en rayon | `Service/LoanReturnTest::testOnTimeReturnHasNoFineAndGoesBackOnTheShelf` |
| Retard : jours × 2 MAD | `testLateReturnCreatesAFineOfDaysLateTimesDailyRate` (4 j → 8 MAD) |
| Plafond de 30 MAD par prêt | `testLateFineIsCappedAt30MadPerLoan` (40 j → 30 MAD) |
| Le **premier** réservant est servi (pas le deuxième), mis de côté 5 jours | `testFirstReserverIsServedNotTheSecond` |
| Retour sur l'autre site → transfert `return_to_home`, puis réception | `testReturnAtTheOtherSiteSendsTheCopyBackHome`, `testNoDuplicateTransferIsCreatedOnReturn` |
| Transfert : réception sur le bon site, une seule fois | `testTransferCannotBeReceivedAtTheWrongSiteNorTwice` |
| **Prolongation** : échéance = aujourd'hui + durée de la formule | `Service/LoanRenewTest::testRenewalSetsDueDateToTodayPlusLoanDays` |
| Prolongation refusée si quelqu'un attend | `testRefusedWhenSomeoneIsWaitingForTheDocument` |
| … au-delà du maximum de la formule | `testRefusedBeyondThePlanMaximumOfRenewals` |
| … si le prêt est en retard | `testRefusedWhenTheLoanIsOverdue` |
| … si l'adhérent est bloqué par ses impayés | `testRefusedWhenMemberIsBlockedByUnpaidFines` |
| **Réservation** refusée si disponible sur le site de retrait | `Service/ReservationServiceTest::testRefusedWhenACopyIsAvailableAtThePickupSite` |
| … au-delà de la limite de la formule, ou en double | `testRefusedBeyondThePlanReservationLimit`, `testRefusedWhenMemberAlreadyHasAnActiveReservationForTheWork` |
| **Imposé 1** : dispo seulement sur l'autre site → acceptée, transfert, file respectée | `testCopyOnlyAvailableAtOtherSiteIsTransferredAndQueueIsRespected` |
| **Imposé 2** : transfert sans file (B, Talborjt ← Hay Mohammadi) | `testTransferWithoutQueue` |
| **Imposé 3** : priorité entre sites (A Talborjt puis B Hay ; retour à Hay → A) | `testPriorityBetweenTwoSitesFollowsReservationOrder` |
| File **FIFO** commune aux deux sites | `testQueueIsServedInReservationOrder` |
| Réservation prête non retirée à J+5 → expirée, passage au suivant | `testUncollectedReadyReservationExpiresAndCopyGoesToTheNextInQueue`, `testExpiredReservationWithoutQueueFreesTheCopy`, `Command/ExpireReservationsCommandTest` |
| Annulation d'une réservation prête → passage au suivant | `testCancellingAReadyReservationPassesTheCopyToTheNext` |
| **Perte** : prix de remplacement, exemplaire `lost` | `Service/LostAndDamagedTest::testLostCopyIsBilledAtReplacementPriceAndLeavesTheStock` |
| **Dégradation** : 20 / 50 MAD (+ retard éventuel), exemplaire `damaged`, plus prêtable | `testDamagedCopyIsBilledFlatFeePlusLatenessAndLeavesTheStock`, `testMinorDamageCosts20Mad`, `testDamagedCopyCannotBeBorrowedAnymore` |
| **Sécurité** : un adhérent ne voit pas les prêts d'un autre (403) | `Functional/MemberLoanAccessTest::testMemberCannotSeeAnotherMembersLoan` (+ 3 autres) |
| **Stats** : taux de rotation = prêts de la période / exemplaires en stock, par type et par site | `Service/StatisticsServiceTest::testRotationRateIsLoansDividedByCopiesInStockPerTypeAndSite` |
| Stats : top des plus empruntés (égalité → titre), limite respectée | `testTopBorrowedIsOrderedByLoanCountThenTitle`, `testTopBorrowedRespectsTheLimit` |
| Stats : jamais empruntés (depuis toujours) | `testNeverBorrowedListsOnlyWorksWithoutAnyLoanEver` |
| **Produit** : recherche par titre et auteur | `Functional/ProductPagesTest::testCatalogSearchFindsByTitleAndByAuthor` |
| Réserver depuis la fiche → visible « En route » dans l'espace adhérent | `testMemberReservesFromTheWorkPageAndSeesItInTheirSpace` |
| POST sans jeton CSRF refusé | `testReserveWithoutCsrfTokenIsRejected` |
| Guichet : prêt puis retour au code-barres, motif de refus affiché | `testLibrarianLendsAndTakesBackAtTheDesk`, `testDeskShowsTheRefusalReason` |
| Guichet, statistiques, back-office interdits aux adhérents | `testPagesAreReservedToTheRightRoles` |
| Filtres vides ou invalides ignorés, jamais d'erreur 400 (anomalie relevée par Zakaria) | `Functional/CatalogFiltersTest` (6 tests, dont la soumission du vrai formulaire) |
| Ouvrir le guichet expire les mises de côté dépassées et sert le suivant (relevé par Zakaria) | `ProductPagesTest::testOpeningTheDeskExpiresOverdueHoldsAndServesTheNextInQueue` |
| Données de démo identiques à chaque rechargement ; scénario Maus vrai (relevé par Zakaria) | `Fixtures/DemoDataTest` (2 tests ; mutation : sans référence fixe, le test échoue) |
| **N4** — ISBN-10/13 : tirets et espaces tolérés, clé vérifiée, conversion 10 → 13, « X » final | `OpenLibrary/IsbnTest` (15 cas) |
| Client Open Library : réponse complète, incomplète, vide (= introuvable), erreur réseau, erreur 503 | `OpenLibrary/OpenLibraryClientTest` |
| Lot = une seule requête, découpage par 50, cache (trouvé et introuvable) | `OpenLibraryClientTest::testSeveralIsbnsAreFetchedInOneRequestThenServedFromCache`, `testLargeBatchesAreSplitIntoChunksOf50` |
| Import : création œuvre + édition + contributeurs, traçabilité (source, importedAt) | `Service/CatalogImportServiceTest::testNewIsbnCreatesWorkEditionAndContributorsWithTraceability` |
| Même titre + même auteur → nouvelle édition de l'œuvre existante | `testSameTitleAndAuthorReusesTheExistingWork` |
| Champ manquant → laissé vide, fiche « à compléter » | `testMissingFieldsMarkTheEditionAsIncomplete` |
| ISBN existant différent → jamais écrasé ; choix champ par champ | `testExistingIsbnWithDifferentDataIsNeverOverwritten`, `testLibrarianChoosesFieldByFieldWhatToTakeFromOpenLibrary` |
| Lot : créé / à compléter / doublon / en conflit / introuvable / invalide ; panne → rien n'est créé | `testBatchReportsEachLineAndUsesASingleRequest`, `testOpenLibraryOutageImportsNothing` |
| Titre traduit (même auteur) : *The Hobbit* propose *Le Hobbit* ; import refusé sans choix explicite | `CatalogImportServiceTest::testTranslatedTitleProposesTheExistingWorksOfTheSameAuthor`, `testTranslatedTitleCannotBeImportedWithoutAnExplicitChoice` |
| Rattacher : le nombre d'œuvres ne change pas, une édition est ajoutée ; « nouvelle œuvre » réutilise le contributeur | `testAttachingToTheExistingWorkAddsAnEditionWithoutCreatingAWork`, `testChoosingANewWorkCreatesItAndReusesTheContributor` |
| Lot : titre traduit → « À vérifier », aucune œuvre ni édition créée, autres lignes traitées | `testBatchMarksATranslatedTitleToReviewWithoutCreatingADuplicate` |
| Écrans d'import, choix explicite à l'aperçu, CSRF, droits, commande console, lecture CSV | `Functional/ImportPagesTest` (7 tests) |
| Guichet : l'exemplaire rendu pour une réservation sur l'autre site est « À envoyer » (en haut de la liste) puis « À réceptionner » (relevé par Zakaria) | `Functional/DeskTransferListsTest`, `Functional/DemoScenarioTest::testDeskTalborjtFollowsTheDemoScenario` (vraies données de démo, étapes 2.2 à 2.5) |
| Guichet : l'encart « Délais dépassés aujourd'hui » reste visible après une autre opération (relevé par Zakaria) | `DemoScenarioTest::testExpiredHoldStaysVisibleAfterTheNextDeskAction` |
| Données de démo identiques quel que soit le jour (relevé par la CI du 02/12) | `Fixtures/DemoDataTest::testTwoLoadsOnDifferentDaysGiveTheSameData` (3 dates) |

## Les tests prouvent-ils vraiment quelque chose ? (contrôle par mutation)

On casse volontairement une règle dans le code et on vérifie qu'au moins un test échoue (la mutation est alors « tuée »). Le code est restauré ensuite. Résultats du 01/12/2026 :

| Mutation | Résultat |
|---|---|
| Verrou `PESSIMISTIC_WRITE` retiré du prêt | tuée : les 2 guichets réussissent, le test de concurrence échoue |
| Quota `>=` changé en `> quota + 1` | tuée (1 test) |
| Plafond de 30 MAD supprimé | tuée (1 test) |
| File servie dans l'ordre inverse | tuée (3 tests) |
| Prolongation acceptée malgré un réservant en attente | tuée (1 test) |
| Disponibilité sur le site de retrait ignorée | tuée (1 test) |

## Statistiques vérifiées sur les données de démo

`docker/mysql/check-stats.sql` recalcule les 3 statistiques en SQL brut, sans passer par le code PHP. Le 01/12/2026, après rechargement des données : les 6 cases de rotation (type × site), le top 10 (ordre compris) et le nombre d'œuvres jamais empruntées (26) sont **identiques** à la page `/statistiques`.

## Import Open Library vérifié en réel (01/12/2026)

- À l'unité : `9782070360024` → « L’étranger », Albert Camus, Gallimard, 1972, 194 p. Rattaché à l'œuvre existante *L'Étranger* (nouvelle édition).
- Lot de 10 lignes : 7 créés, 1 déjà au catalogue (identique), 1 ISBN invalide, 1 doublon, en une seule série de requêtes (≈ 5 s). Commande console : 3 lignes, résultat cohérent.
- Limite constatée : les éditions en anglais (*The Hobbit*…) créent une nouvelle œuvre au lieu d'être rattachées au titre français (DECISIONS D22).
- Base de démo remise à zéro ensuite (`composer demo-reset`, 7/7).
