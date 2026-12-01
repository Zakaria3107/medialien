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

**Décision.** Nom du produit, du dépôt GitHub (`medialien`), du projet Docker (`name: medialien`) et de la base MySQL : **MediaLien**. Le dossier local de travail garde son ancien nom, ce qui n'a pas d'effet : le nom du projet Docker est fixé dans `compose.yaml`.

**Pourquoi.** Choix de Zakaria : un nom en français, court, qui évoque le lien entre les deux médiathèques (transferts, file d'attente commune). Le renommage a été fait avant le premier push et avant toute donnée. Les premiers commits mentionnent encore « Maktaba » : on les laisse tels quels, puisque l'historique ne se réécrit pas.
