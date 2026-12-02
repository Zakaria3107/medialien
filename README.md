# MediaLien

[![CI](https://github.com/Zakaria3107/medialien/actions/workflows/ci.yml/badge.svg)](https://github.com/Zakaria3107/medialien/actions/workflows/ci.yml)

**MediaLien relie les deux médiathèques de quartier d'Agadir, Talborjt et Hay Mohammadi, en un seul réseau.** L'adhérent cherche dans un catalogue commun, emprunte, prolonge et réserve un document, puis le retire dans la médiathèque de son choix. Au guichet, le bibliothécaire prête et reprend au code-barres, et l'application lui dit aussitôt quoi faire du livre : le mettre de côté, l'envoyer à l'autre site ou le ranger.

Projet réalisé pour le **PFE Challenge EMC**, sujet 4 « Gestion d'un réseau de médiathèques ». Stack : Symfony 7.4, PHP 8.3, MySQL 8.4, Doctrine ORM et migrations, Twig + Bootstrap 5 (sans Node), EasyAdmin 4, Docker (FrankenPHP).

| Catalogue | Fiche d'une œuvre | Statistiques |
|---|---|---|
| ![Catalogue](docs/screenshots/catalogue.jpg) | ![Fiche œuvre](docs/screenshots/fiche-oeuvre.jpg) | ![Statistiques](docs/screenshots/statistiques.jpg) |

## Démarrage rapide

Prérequis : Docker. Guide complet et dépannage : **[INSTALL.md](INSTALL.md)**.

```bash
git clone https://github.com/Zakaria3107/medialien.git
cd medialien
docker compose up --build
```

Ouvrir **http://localhost:8080**. Sur une machine propre, comptez environ 2 min 30 de build puis environ 1 min d'initialisation : base, migrations et données de démo sont chargées automatiquement.

**Comptes de démo** (mot de passe `demo1234`, données fictives) : `admin@`, `biblio.talborjt@`, `biblio.hay@`, `adherent@` (Salma : retard, réservation), `adherent.bloque@` (54 MAD d'impayés), tous en `@medialien.test`.
Scénario de démonstration de 10 minutes : **[docs/DEMO.md](docs/DEMO.md)**. Avant chaque répétition : `docker compose exec php composer demo-reset`.

## Niveaux atteints

| Niveau | État | Détail |
|---|---|---|
| **1 — Modéliser** | ✅ | 14 entités : Œuvre → Édition → Exemplaire (modèle FRBR simplifié), contributeurs avec rôle à deux niveaux, montants en centimes, statuts en enums. 3 migrations. Données de démo réalistes et reproductibles (174 œuvres, 422 exemplaires, 120 adhérents, ~700 prêts), 14 invariants vérifiés en SQL. Back-office EasyAdmin. |
| **2 — Règles** | ✅ | Quotas et durées par formule, abonnement, blocage au-delà de 50 MAD d'impayés, retard à 2 MAD/jour plafonné à 30 MAD, prolongation, **file d'attente commune aux deux sites**, transferts, mise de côté de 5 jours puis expiration, perte et dégradation. Verrou `SELECT … FOR UPDATE` contre le double prêt, prouvé par un test à 2 processus. |
| **3 — Produit** | ✅ | Comptes et rôles (adhérent, bibliothécaire, administrateur), catalogue public avec recherche, espace adhérent, guichet pensé pour aller vite, statistiques (taux de rotation, top 10, jamais empruntés) vérifiées contre un recalcul SQL. |
| **4 — API** | ✅ | Open Library : fiche depuis un ISBN à l'unité (aperçu, puis création) et par lot (liste, CSV, commande console). Jamais d'écrasement silencieux, fiches « à compléter », comparaison champ par champ, titres traduits soumis au choix du bibliothécaire. Vérifié en réel. |
| **5 — Livrer** | ✅ | `docker compose up --build` sur un **clone neuf avec base vierge** : application et démo accessibles, 104 tests verts dans le clone (108 depuis). CI GitHub Actions verte. [INSTALL.md](INSTALL.md). |

## Tests

```bash
docker compose exec php bin/phpunit
```

Résultat attendu : **`OK (108 tests, 361 assertions)`** (environ 50 s, aucun appel réseau). Chaque règle est reliée à son test dans **[docs/TESTS.md](docs/TESTS.md)**. Un contrôle par mutation vérifie que les tests détectent une règle volontairement cassée. Compter les tests sans les lancer : `docker compose exec php sh -c "bin/phpunit --list-tests | grep -c '^ - '"` → `108`.

## Ce qui reste à faire (honnêtement)

- **Notifications** : l'adhérent n'est prévenu ni par email ni par SMS quand sa réservation est prête. Il le voit seulement dans son espace.
- **Paiement des amendes** : seulement à l'accueil, via le back-office (pas de paiement en ligne).
- **Ajout d'exemplaires après un import ISBN** : il se fait dans le back-office, sans scan au code-barres ni caméra.
- **Rapprochement des auteurs** : un nom translittéré différemment (« Dostoïevski » / « Dostoevsky ») n'est pas reconnu à l'import. Il n'existe pas non plus d'outil de fusion d'œuvres en doublon (DECISIONS D22).
- **Expiration des mises de côté** : faite à l'ouverture du guichet ou de l'espace adhérent, et au démarrage. En production, il faudrait aussi un cron horaire (D20).
- **Qualité outillée** : PHPStan et PHP-CS-Fixer, prévus au cadrage, n'ont pas été mis en place, faute de temps. La CI exécute le lint YAML/Twig/conteneur, la validation du schéma Doctrine et toute la suite PHPUnit.
- **Mode production** : l'image Docker tourne en mode développement (barre de debug, fixtures). Une configuration de production (`APP_ENV=prod`, HTTPS, secrets) reste à écrire.

## Documentation

- [INSTALL.md](INSTALL.md) — installation, commandes utiles, dépannage
- [docs/DEMO.md](docs/DEMO.md) — scénario de démonstration pas à pas
- [docs/MODELE.md](docs/MODELE.md) — modèle de données (diagramme Mermaid) et justification des choix
- [docs/DECISIONS.md](docs/DECISIONS.md) — journal daté des décisions, dont les réponses aux 5 « Questions à trancher »
- [docs/TESTS.md](docs/TESTS.md) — chaque règle métier et le test qui la prouve
