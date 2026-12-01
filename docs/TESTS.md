# Tests — chaque règle métier est prouvée par un test

```
docker compose exec php bin/phpunit   # attendu : OK (61 tests, 201 assertions)
```

**61 tests, 201 assertions, environ 40 s** (dont 2 rechargements complets des données de démo). Base MySQL de test réelle (`medialien_test`), remise à zéro après chaque test (DAMA : transaction annulée). Le temps est simulé (`MockClock`) : « aujourd'hui » vaut le 01/12/2026 à 10 h, et on avance de N jours pour tester retards et expirations.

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
