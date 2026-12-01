# MediaLien

Outil de gestion pour un réseau de deux médiathèques de quartier à Agadir (Talborjt et Hay Mohammadi) : catalogue, adhérents, prêts, réservations, pénalités et circulation des exemplaires entre sites.

Projet réalisé pour le **PFE Challenge EMC**, sujet 4 « Gestion d'un réseau de médiathèques ». Stack : Symfony 7.4, PHP 8.3, MySQL 8.4, Doctrine, Docker (FrankenPHP).

## État d'avancement

| Niveau | Statut |
|---|---|
| 0 — Squelette + Docker | ✅ l'application démarre et répond sur http://localhost:8080 |
| 1 — Modéliser | ✅ 14 entités, 3 migrations, données de démo cohérentes (14 invariants vérifiés), back-office EasyAdmin |
| 2 — Règles + tests | ✅ prêt, retour, prolongation, réservation (file commune aux deux sites), transferts, pénalités, perte/dégradation, concurrence — 104 tests au total ([docs/TESTS.md](docs/TESTS.md)) |
| 3 — Produit | ✅ catalogue public avec recherche, espace adhérent (prolonger, réserver, annuler), guichet bibliothécaire, statistiques (rotation, top 10, jamais empruntés — vérifiées contre un recalcul SQL) |
| 4 — API Open Library | ✅ fiche depuis un ISBN à l'unité (aperçu, puis création) et par lot (texte, CSV, commande console) ; jamais d'écrasement silencieux, fiches « à compléter », comparaison champ par champ — vérifié en réel |
| 5 — Livrer | ⏳ à faire |

## Démarrage rapide

Prérequis : Docker Desktop.

```bash
git clone https://github.com/Zakaria3107/medialien.git
cd medialien
docker compose up --build
```

Puis ouvrir http://localhost:8080 (premier démarrage : environ 1 min de build, puis environ 30 s d'initialisation de la base).

## Comptes de démonstration

Mot de passe commun : `demo1234` (données 100 % fictives).

| Compte | Rôle |
|---|---|
| `admin@medialien.test` | Administrateur (back-office complet) |
| `biblio.talborjt@medialien.test` | Bibliothécaire, site Talborjt |
| `biblio.hay@medialien.test` | Bibliothécaire, site Hay Mohammadi |
| `adherent@medialien.test` | Adhérente : 3 prêts dont 1 en retard, 2e dans la file de *Maus*, 8 MAD d'amende |
| `adherent.bloque@medialien.test` | Adhérent bloqué : 54 MAD d'amendes impayées (> 50 MAD) |

Pages principales :
- Catalogue public : http://localhost:8080/catalogue
- Espace adhérent : http://localhost:8080/mon-espace
- Guichet bibliothécaire : http://localhost:8080/guichet
- Statistiques : http://localhost:8080/statistiques
- Import par ISBN (Open Library) : http://localhost:8080/guichet/import
- Back-office (EasyAdmin) : http://localhost:8080/admin

## Tests

Depuis le dossier du projet (celui qui contient `compose.yaml`) :

```bash
docker compose exec php bin/phpunit
```

Résultat attendu à ce jour : **`OK (104 tests, 331 assertions)`**, en environ 40 s. Aucun groupe n'est exclu : `phpunit.dist.xml` exécute tout le dossier `tests/`. Ajouter `--testdox` affiche le nom de chaque test.

Vérifier rapidement le nombre de tests sans les exécuter :

```bash
docker compose exec php sh -c "bin/phpunit --list-tests | grep -c '^ - '"   # → 104
```

Si le nombre est plus faible, le conteneur sert probablement une autre copie du projet : vérifier avec `git log -1` dans le dossier courant et `docker compose ps`.
La base de test est préparée automatiquement au démarrage (sinon : `docker compose exec php composer test`).

## Documentation

- [docs/DEMO.md](docs/DEMO.md) — scénario de démonstration pas à pas (10 min)
- [docs/DECISIONS.md](docs/DECISIONS.md) — journal daté des décisions et réponses aux « Questions à trancher »
- [docs/MODELE.md](docs/MODELE.md) — modèle de données (diagramme Mermaid) et justification des choix
- `INSTALL.md` — guide d'installation (phase 5)
