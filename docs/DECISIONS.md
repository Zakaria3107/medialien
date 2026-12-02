# Journal des décisions

Chaque entrée est datée. Format : décision, puis justification. Fuseau : Africa/Casablanca.

---

## 2026-11-30 — D1. Sujet et stack

**Décision.** Sujet 4 (réseau de médiathèques). Symfony 7.4, PHP 8.3, MySQL 8.4, Doctrine ORM et migrations, Twig + Bootstrap 5 via AssetMapper (sans Node), EasyAdmin 4 pour le back-office, PHPUnit.

**Pourquoi.** Le domaine a de vraies règles métier (quotas, file d'attente, pénalités, transferts), donc il y a de la matière pour N2 et les tests. On peut aussi les expliquer sans jargon. Twig + AssetMapper évitent une chaîne Node, ce qui fait moins d'outils à installer et à justifier.

## 2026-12-01 — D2. Docker : FrankenPHP plutôt que php-fpm + nginx

**Décision.** Un conteneur `php` (image `dunglas/frankenphp`, PHP 8.3) qui sert aussi le HTTP, et un conteneur `database` (MySQL 8.4) avec healthcheck.

**Pourquoi.** Un seul conteneur pour le web et PHP, et aucune config nginx/fastcgi à écrire ni à déboguer. php-fpm + nginx aurait marché aussi, mais demande deux conteneurs et un fichier de config de plus pour le même résultat ici.

## 2026-12-01 — D3. MySQL reste dans le réseau Docker

**Décision.** Le service `database` n'expose aucun port sur l'hôte. On y accède avec `docker compose exec database mysql …`.

**Pourquoi.** Moins de surface d'exposition, et pas de conflit avec un MySQL local (le port 3306 est déjà pris par XAMPP sur la machine de dev). MySQL 8.4 est la version LTS de MySQL 8.

## 2026-12-01 — D4. Aucun secret dans l'historique

**Décision.** Le squelette Symfony génère un `APP_SECRET` dans `.env.dev`. Il a été vidé **avant** le premier commit. L'entrypoint Docker génère un `APP_SECRET` aléatoire dans `.env.local`, qui est ignoré par Git. Les mots de passe MySQL de `compose.yaml` sont des valeurs par défaut de dev local, surchargeables via `.env.local`, et la base n'est pas exposée.

**Pourquoi.** Une valeur commitée reste pour toujours dans l'historique, et l'historique ne doit pas être réécrit. Il fallait donc s'en occuper avant le premier commit.

## 2026-12-01 — D5. Fins de ligne LF partout

**Décision.** `.gitattributes` : `* text=auto eol=lf`, sauf `.bat`/`.ps1` en CRLF.

**Pourquoi.** Le développement se fait sous Windows mais le code tourne dans un conteneur Linux. Un `entrypoint.sh` en CRLF fait échouer le démarrage (`/bin/sh^M`). C'est un peu plus strict que `* text=auto` seul : on force aussi LF dans la copie de travail.

---

## Questions à trancher

### Q1. Deux éditions d'un même roman sont-elles la même œuvre ? — 2026-11-30

**Oui.** Modèle FRBR simplifié en trois niveaux :
- **Work** (œuvre) : le contenu intellectuel, par exemple « L'Étranger ».
- **Edition** : une publication précise, avec ISBN, éditeur, année, langue, traducteur.
- **Copy** (exemplaire) : l'objet physique, avec un code-barres et un site.

On **réserve une œuvre**, pas une édition : l'adhérent veut lire le roman, n'importe quel exemplaire de n'importe quelle édition le sert. Une adaptation DVD est une **autre** œuvre (contenu et réalisateur différents).

### Q2. Un adhérent peut-il réserver un document disponible uniquement dans l'autre site ? — 2026-12-01

**Oui.**

> **Règle.** Le critère est la disponibilité sur le **site de retrait** ; si l'exemplaire n'est disponible que sur l'autre site, la réservation est servie par transfert, dans le respect de l'ordre de la file d'attente.

En pratique :
- Un exemplaire est `available` sur le site de retrait choisi : **réservation refusée**. On indique à l'adhérent qu'il peut l'emprunter directement en rayon.
- Aucun exemplaire disponible sur le site de retrait, mais un l'est sur l'autre site : la réservation est acceptée. Si personne n'attend devant l'adhérent, l'exemplaire lui est affecté tout de suite, il passe `in_transit` et un `Transfer` (raison `reservation`) est créé vers le site de retrait. La réservation passe `ready` à la réception du transfert.
- Aucun exemplaire disponible nulle part : la réservation est acceptée et rejoint la file (`waiting`).

**Pourquoi.** Pour l'adhérent, la seule question est « puis-je l'avoir là où je viens ? ». Avec l'ancienne règle (refus dès qu'un exemplaire est disponible dans le réseau), un habitant de Talborjt devait traverser la ville pour un livre posé à Hay Mohammadi. Le transfert existe justement pour ça.

*Contexte.* Le cahier des charges initial (prompt de travail) contenait les deux règles contradictoires. L'agent IA a signalé la contradiction, Zakaria l'a relue, confirmée et a tranché comme ci-dessus.

#### File d'attente commune aux deux sites — 2026-12-01

> Pour une même œuvre, la file d'attente est **unique et commune aux deux sites**. Elle suit l'ordre des réservations (`createdAt`, puis `id` en cas d'égalité), quel que soit le site de retrait choisi.

Conséquence : quand un exemplaire de l'œuvre se libère (retour, expiration d'une mise de côté, réception), il est affecté au **premier de la file**, même s'il est revenu sur l'autre site. Dans ce cas, un transfert est créé vers le site de retrait de ce réservant. Les suivants restent `waiting`, sans exemplaire affecté.

*Exemple.* A réserve pour Talborjt, puis B réserve pour Hay Mohammadi. Un exemplaire est rendu à Hay Mohammadi : il est affecté à **A** et transféré vers Talborjt, et B continue d'attendre.

**Pourquoi.** C'est la règle la plus juste (premier arrivé, premier servi) et la plus simple à expliquer et à tester. On a écarté une file par site : elle aurait permis à B de passer devant A juste parce que le livre est revenu « de son côté ». Le coût d'un transfert (quelques jours) est accepté.

**Invariant qui en découle.** Tant qu'une réservation `waiting` existe pour une œuvre, aucun exemplaire de cette œuvre ne reste `available` : il est affecté dès sa libération. Une nouvelle réservation se place donc toujours **en fin de file**.

### Q3. Combien de temps un document réservé reste-t-il mis de côté ? — 2026-11-30

**5 jours** après le passage en `ready` (`holdUntil = readyAt + 5 jours`). Passé ce délai, la commande `app:reservations:expire` met la réservation `expired` et affecte l'exemplaire au suivant de la file (avec transfert si besoin), ou le remet `available`.

**Pourquoi.** C'est assez pour un adhérent qui passe une fois par semaine, et assez court pour ne pas bloquer la file. La valeur est centralisée et facile à changer.

### Q4. Auteurs multiples, traducteurs, illustrateurs ? — 2026-11-30

Deux tables de liaison avec **rôle** et **position** (ordre d'affichage) :
- `WorkContributor` (œuvre) : `author`, `scriptwriter`, `director`. L'auteur ne change pas d'une édition à l'autre.
- `EditionContributor` (édition) : `translator`, `illustrator`, `prefacer`. Le traducteur dépend de l'édition.

**Pourquoi.** Une simple colonne « auteur » ne gère ni les co-auteurs ordonnés, ni le cas d'une BD (scénariste + dessinateur), ni deux traductions d'un même roman.

### Q5. Open Library renvoie des données incomplètes ou différentes ? — 2026-11-30

**Jamais d'écrasement silencieux.**
- Champ manquant : laissé vide, fiche marquée `incomplete` et listée dans « fiches à compléter ».
- Données différentes d'une fiche existante : écran de comparaison champ par champ, où le bibliothécaire choisit.
- On garde `source` (`manual` / `open_library`) et `importedAt` pour la traçabilité.

**Pourquoi.** Le catalogue saisi par un bibliothécaire a plus de valeur qu'une source externe parfois approximative. L'humain garde la décision.

---

## Règles métier chiffrées

### R1. Pénalité de retard — 2026-12-01

**2 MAD par jour de retard** (200 centimes), **plafonnée à 30 MAD par prêt** (3 000 centimes), identique pour toutes les formules. Elle est calculée au retour : `min(joursDeRetard × 200, 3000)` centimes.

**Pourquoi.** Le prompt ne chiffrait pas l'amende par formule. Un taux unique est plus simple à comprendre au guichet. Le plafond évite des montants démesurés pour un livre oublié. Les montants sont en centimes (entiers) pour éviter les erreurs d'arrondi des flottants.

---

## 2026-12-01 — D6. Le produit s'appelle MediaLien (et non plus Maktaba)

**Décision.** Nom du produit, du dépôt GitHub (`medialien`), du projet Docker (`name: medialien`) et de la base MySQL : **MediaLien**. Le nom du projet Docker est fixé dans `compose.yaml` : il ne dépend pas du nom du dossier où l'on clone le dépôt.

**Pourquoi.** Choix de Zakaria : un nom en français, court, qui évoque le lien entre les deux médiathèques (transferts, file d'attente commune). Le renommage a été fait avant le premier push et avant toute donnée. Les premiers commits mentionnent encore « Maktaba » : on les laisse tels quels, puisque l'historique ne se réécrit pas.

---

## 2026-12-01 — D7. Rôle « dessinateur » au niveau de l'œuvre

**Décision.** Rôles d'œuvre : `author`, `scriptwriter`, `artist` (dessinateur), `director`. Rôles d'édition : `translator`, `illustrator`, `prefacer`.

**Pourquoi.** Le cahier des charges initial plaçait « illustrateur » au seul niveau de l'édition. Pour une BD, le dessinateur (Uderzo) est co-créateur de l'œuvre au même titre que le scénariste (Goscinny) : il ne change pas d'une édition à l'autre. L'illustrateur d'une réédition reste, lui, au niveau de l'édition.

## 2026-12-01 — D8. Circulation en lecture seule dans le back-office

**Décision.** Dans EasyAdmin, les prêts, réservations, transferts et pénalités sont consultables mais pas modifiables. Le statut d'un exemplaire n'est pas éditable à la main.

**Pourquoi.** Un prêt créé à la main contournerait les règles (quota, abonnement, amendes, file d'attente). Toute modification passe par les services métier (`LoanService`, `ReservationService`…, phase 2) et par les écrans de guichet (phase 3).

## 2026-12-01 — D9. Entités instanciables sans argument

**Décision.** Les entités ont un constructeur sans argument obligatoire, des contraintes de validation (`NotNull`, `NotBlank`) et des constructeurs nommés (`Loan::create(...)`) pour le code métier.

**Pourquoi.** EasyAdmin crée les objets avec `new Entity()`. Une première version avec arguments obligatoires aurait fait échouer tous les boutons « Créer » du back-office. Le problème a été repéré à la relecture, avant tout test.

## 2026-12-01 — D10. Pendant un transfert, `currentSite` reste le site de départ

**Décision.** Un exemplaire en transfert a le statut `in_transit` et garde `currentSite` = site de départ jusqu'à la réception, où `currentSite` devient le site d'arrivée.

**Pourquoi.** Le guichet du site de départ voit ce qu'il doit envoyer, celui d'arrivée ce qu'il doit réceptionner (via `Transfer.toSite`). Un exemplaire n'est jamais « nulle part ».

## 2026-12-01 — D11. Données de démo : titres réels, ISBN fictifs, personnes fictives

**Décision.** 174 œuvres réelles saisies en dur. Les ISBN sont **générés** (préfixe 979-10-99, clé de contrôle valide). Les adhérents combinent au hasard des prénoms et noms courants, avec des emails en `@exemple.test`. Génération déterministe (graine fixe) et contrôlée par `docker/mysql/check-fixtures.sql`.

**Pourquoi.** Inventer de « vrais » ISBN de mémoire risquait d'en attribuer de faux à de vrais livres. Mieux vaut des ISBN ouvertement fictifs, et de vrais ISBN uniquement via Open Library (phase 4). Aucune donnée personnelle réelle.

## 2026-12-01 — D12. Interface sans Turbo, CSRF « stateless » de Symfony 7.4 conservé

**Décision.** `symfony/ux-turbo` retiré (navigation classique). Protection CSRF du pack webapp conservée : jeton du formulaire + vérification de l'en-tête `Origin` ou d'un cookie posé par le contrôleur Stimulus `csrf_protection`. Déconnexion protégée par jeton (`logout_path()`), connexion limitée à 5 tentatives par minute.

**Pourquoi.** Turbo ajoute du comportement implicite (formulaires en AJAX, cache de pages) difficile à déboguer et à expliquer, pour un gain faible ici.

---

## 2026-12-01 — D13. Retour sur l'autre site : l'exemplaire rentre chez lui (pas de « stock flottant »)

**Décision.** Rendu sur un autre site que son site d'origine, et sans réservation en attente, un exemplaire repart vers son site d'origine (`Transfer` `return_to_home`). Si quelqu'un l'attend, il va d'abord au premier de la file.

**Pourquoi.** Chaque site garde son fonds : inventaire, statistiques par site et responsabilité des exemplaires restent simples. Le « stock flottant » économise des trajets mais déséquilibre les collections sans que personne ne le décide. L'alternative reste possible : il suffirait de supprimer la branche « renvoyer chez lui » dans `ReservationService::allocateFreedCopy()`.

## 2026-12-01 — D14. Précisions sur les pénalités et les blocages

- **Seuil de blocage** : « impayés > 50 MAD ». 50,00 MAD pile n'est pas bloquant, 50,01 MAD l'est (testé).
- Le blocage empêche **l'emprunt et la prolongation**, pas la réservation : réserver ne fait sortir aucun document, et le prêt sera de toute façon refusé tant que les impayés ne sont pas réglés.
- **Perte** : prix de remplacement de l'édition, **sans** amende de retard en plus (le remplacement couvre le préjudice).
- **Dégradation** : forfait de 20 MAD (légère) ou 50 MAD (grave), **plus** l'amende de retard si le document revient en retard. Ce sont deux fautes distinctes.
- La réservation exige un abonnement valide. On ne peut pas réserver un document qu'on a déjà en prêt, ni deux fois la même œuvre.

## 2026-12-01 — D15. Transactions : pas de `wrapInTransaction()`

**Décision.** Les services ouvrent leurs transactions avec `TransactionalTrait`. Un refus métier (`BusinessRuleException`) annule la transaction sans fermer l'EntityManager. Une erreur technique annule et ferme. Toutes les vérifications ont lieu **avant** la moindre modification.

**Pourquoi.** Un test l'a révélé : `EntityManager::wrapInTransaction()` ferme l'EntityManager à toute exception. Après un simple « quota atteint », la suite de la requête ne pouvait plus accéder à la base.

## 2026-12-01 — D16. Prouver le verrou : deux processus, une pause volontaire

**Décision.** Le test de concurrence lance deux fois `app:loan:checkout` en parallèle (deux processus, deux connexions MySQL : deux guichets). Une option `--pause-ms` endort chaque processus 1,5 s après ses vérifications.

**Pourquoi.** Sans cette pause, la fenêtre de course dure quelques millisecondes : le test passerait même sans verrou et ne prouverait rien. Avec elle, le résultat est déterministe. La preuve a été faite : verrou retiré, deux prêts sont créés et le test échoue (docs/TESTS.md).

---

## 2026-12-01 — D17. Définition des statistiques

- **Taux de rotation** = prêts commencés pendant la période ÷ exemplaires en stock aujourd'hui (hors perdus, abîmés, retirés), par type et par site. Les prêts sont comptés **sur le site où ils ont été faits**, les exemplaires **sur leur site d'origine**. S'il n'y a aucun exemplaire, on n'affiche pas de taux (« — ») plutôt qu'une division par zéro.
- **Plus empruntés** : nombre de prêts par **œuvre** (toutes éditions confondues) sur la période ; à égalité, ordre alphabétique.
- **Jamais empruntés** : œuvres sans aucun prêt **depuis toujours** (pas seulement sur la période). Une œuvre empruntée il y a deux ans n'est pas « jamais empruntée ».

**Pourquoi.** Ce sont les définitions les plus simples à expliquer et à recalculer à la main. `docker/mysql/check-stats.sql` les recalcule en SQL brut pour vérifier la page.

## 2026-12-01 — D18. Guichet : pas d'étape « envoyé » distincte

**Décision.** Un transfert est créé `in_transit` dès que le retour (ou la réservation) le décide. Le site de départ le voit dans « À envoyer (navette) », celui d'arrivée dans « À réceptionner », jusqu'à la réception.

**Pourquoi.** Entre deux médiathèques d'un même quartier, la navette passe chaque jour : une étape « mis dans la navette » ajouterait un clic sans information utile. Elle pourrait être ajoutée (statut `to_send`) si les délais devenaient un sujet.

## 2026-12-01 — D19. Données de démo : jamais de date dans le futur

Un prêt « du jour » recevait une heure tirée entre 9 h et 18 h ; chargées à 5 h du matin, les données contenaient donc des prêts *postérieurs* à maintenant. L'écart a été repéré en comparant la page des statistiques à un recalcul SQL (1 prêt de différence sur 2 cases). Correction dans les fixtures, plus un nouvel invariant « aucune date dans le futur » dans `check-fixtures.sql`. MySQL a aussi été passé à `+01:00` : il restait en UTC, ce qui faussait `NOW()` dans les scripts de contrôle.

---

## 2026-12-01 — D20. Mises de côté dépassées : traitement automatique, sans cron

**Constat (Zakaria, checkpoint 3).** Au guichet de Talborjt, une réservation « prête » dont la date limite était passée restait affichée tant qu'on ne cliquait pas sur « Traiter les délais dépassés ». La commande `app:reservations:expire` existait, mais rien ne la lançait : il n'y a pas de cron dans le conteneur.

**Décision.** L'expiration (`ReservationService::expireOverdue()`) est lancée :
1. **à l'ouverture du guichet** : le bibliothécaire voit aussitôt un message (« la réservation de X a expiré ; l'exemplaire est passé au suivant ») et les listes sont à jour ;
2. **à l'affichage de l'espace adhérent** : une mise de côté dépassée n'y apparaît plus « prête » ;
3. **au démarrage du conteneur** (entrypoint).

La commande reste disponible pour un vrai cron en production (`0 * * * * bin/console app:reservations:expire`).

**Pourquoi.** C'est le plus simple qui donne un résultat juste au moment où quelqu'un regarde, sans ajouter de service (cron, Symfony Scheduler + worker Messenger). L'opération est idempotente et ne coûte qu'une requête indexée quand il n'y a rien à expirer.
**Limite assumée.** Un GET qui écrit en base n'est pas « pur ». C'est acceptable ici parce que c'est l'application d'une règle temporelle déjà due, pas une action de l'utilisateur. En production, le cron horaire ferait l'essentiel du travail.

## 2026-12-01 — D21. Données de démo reproductibles et scénario écrit explicitement

**Constat (Zakaria, checkpoint 3).** Le scénario annoncé (« Maus rendu à Talborjt → à envoyer à Hay ») ne se produisait pas : le 1er de la file retirait à Talborjt. L'application avait raison, c'était le scénario qui était faux. Il avait été rédigé à partir d'un chargement précédent, et la graine Faker fixe ne suffisait pas : l'**heure** du chargement changeait le tirage aléatoire.

**Décision.** Les fixtures partent d'une référence fixe (aujourd'hui à 0 h). Le scénario de démonstration n'est plus laissé au hasard : *Maus* entièrement prêté, 1er de la file à Hay Mohammadi, Salma 2e à Talborjt. `tests/Fixtures/DemoDataTest.php` vérifie que deux chargements à 5 h 21 et à 21 h 47 sont identiques, et que le scénario est vrai. Le scénario pas à pas est dans `docs/DEMO.md` et a été **rejoué** dans le navigateur.

---

## 2026-12-01 — D22. Import Open Library : choix techniques

- **API** : `GET /api/books?bibkeys=ISBN:a,ISBN:b&format=json&jscmd=data`. Une requête porte jusqu'à 50 ISBN : un lot de 10 ISBN = 1 seul appel.
- **Client dédié** `open_library.client` : délai de 5 s sans réponse (10 s au total), User-Agent `MediaLien/1.0 (<OPEN_LIBRARY_CONTACT>)`, comme Open Library le demande. Le contact par défaut est `contact@example.com` : aucune donnée personnelle n'est envoyée tant qu'on ne le personnalise pas dans `.env.local`.
- **Cache** (pool `cache.app`) : 1 jour pour un ISBN trouvé, 1 heure pour un introuvable. L'aperçu puis la création ne refont pas l'appel.
- **ISBN** : ISBN-10 et ISBN-13 acceptés (tirets, espaces), clé de contrôle vérifiée, toujours stockés en ISBN-13. Un ISBN invalide n'est jamais envoyé à l'API.
- **Panne d'Open Library** : message clair, **rien n'est créé** (pas d'import partiel d'un lot).
- **Réutilisation d'une œuvre** : même titre **et** même premier auteur qu'une œuvre existante → nouvelle édition de cette œuvre (Q1). La comparaison se fait en MySQL, insensible à la casse et aux accents ; les apostrophes typographiques sont normalisées. En réel : `9782070360024` (« L’étranger ») a été rattaché à *L'Étranger*, `9782070368228` à *1984*.
- **Exemplaires** : l'import crée l'œuvre et l'édition, pas les exemplaires. Le bibliothécaire les ajoute au moment où il équipe le livre (code-barres physique).
- **Ce que le bibliothécaire peut reprendre** d'Open Library sur une fiche existante : titre, éditeur, année, pages, couverture. Les auteurs sont affichés dans la comparaison, mais se corrigent dans le back-office : remplacer des liens auteur ↔ œuvre partagés par d'autres éditions est trop risqué en un clic.

**Titres traduits (ajusté le 01/12, à la demande de Zakaria).** D'après Q1, une traduction est une **édition** de la même œuvre. Or le rapprochement par titre créait un doublon : *The Hobbit* ne retrouvait pas *Le Hobbit* (constaté en réel). Désormais :
- titre **et** auteur identiques → rattachement automatique, comme avant ;
- titre différent mais **œuvres du même auteur au catalogue** → à l'unité, l'aperçu les propose et le bibliothécaire choisit **explicitement** « Rattacher à cette œuvre » ou « Créer une nouvelle œuvre » (aucun choix coché par défaut, import refusé sans choix) ;
- en lot, ces lignes sont marquées **« À vérifier »** et **rien n'est créé** pour elles, avec un lien « Choisir » vers l'aperçu ; les autres lignes sont traitées normalement ;
- auteurs comparés sans espaces, points, accents ni casse : « J.R.R. Tolkien » (Open Library) = « J. R. R. Tolkien » (catalogue).

Vérifié en réel : *The Hobbit* propose *Le Hobbit* ; *Nineteen eighty-four* propose *1984* et *La Ferme des animaux* (même auteur : le bibliothécaire tranche). **Limite restante :** un auteur écrit très différemment (translittération « Dostoïevski » / « Dostoevsky ») n'est pas reconnu, donc rien n'est proposé et une nouvelle œuvre est créée. On pourrait s'appuyer sur l'identifiant d'auteur d'Open Library, à stocker sur `Contributor`.

## 2026-12-02 — D23. Données de démo identiques quel que soit le jour

**Constat (CI du 02/12).** Les tests qui rejouent la démo sur les vraies fixtures passaient le 1er décembre et échouaient le 2 : le 1er de la file de *Maus* n'était plus le même. D21 garantissait seulement des données identiques **au sein d'une même journée**. Deux causes :
1. des dates de prêts passés tirées entre deux **timestamps**. La largeur de la fenêtre en secondes varie d'une heure selon qu'elle contient ou non le changement d'heure du Ramadan (fuseau `Africa/Casablanca`), ce qui décalait tout le tirage aléatoire ;
2. des abonnements de « +1 an », dont la durée varie avec les années bissextiles.

**Décision.** Tirer un **nombre de jours** (calculé sur les dates seules, en UTC) et fixer l'abonnement à 365 jours. `DemoDataTest` compare désormais 3 dates (01/12/2026, 02/12/2026, 15/03/2027). DEMO.md et `app:demo:check` décrivent le nouveau scénario, stable : 1re de la file de Maus = Kenza Sqalli (ML-00020, Hay), mise de côté dépassée = *Vol de nuit* (Kenza Tazi, Hay). Le jour de l'entretien, `demo-reset` redonnera exactement ce scénario.
