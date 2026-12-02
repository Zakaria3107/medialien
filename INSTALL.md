# Installation de MediaLien

Une seule chose à installer : **Docker**. PHP, Composer, MySQL et le serveur web tournent dans des conteneurs.

## 1. Prérequis

| | |
|---|---|
| Docker Desktop (Windows / macOS) ou Docker Engine + Compose v2 (Linux) | `docker compose version` doit répondre |
| Git | pour cloner le dépôt |
| Port **8080** libre | sinon, voir « Port déjà utilisé » |
| ~3 Go d'espace disque, 4 Go de RAM pour Docker | images PHP + MySQL |
| Accès Internet | au premier démarrage (images, dépendances) et pour l'import Open Library |

## 2. Installer et lancer

```bash
git clone https://github.com/Zakaria3107/medialien.git
cd medialien
docker compose up --build
```

Au premier lancement, le conteneur `php` :
1. génère un `APP_SECRET` dans `.env.local` (fichier non versionné) ;
2. installe les dépendances Composer ;
3. attend MySQL, crée la base et applique les migrations ;
4. prépare la base de test (`medialien_test`) ;
5. **charge les données de démonstration si la base est vide** (jamais d'écrasement ensuite).

C'est prêt quand le journal affiche `[entrypoint] Prêt : http://localhost:8080`.

**Durées mesurées sur une machine propre** (clone neuf, base vierge, Windows 11 + Docker Desktop, 01/12/2026) : environ 2 min 35 de build, puis environ 1 min d'initialisation.

Ouvrir **http://localhost:8080**.

Pour lancer en arrière-plan : `docker compose up --build -d`, puis `docker compose logs -f php` pour suivre l'initialisation.

## 3. Comptes de démonstration

Mot de passe commun : **`demo1234`**. Toutes les données sont fictives.

| Compte | Rôle | Ce qu'on peut y voir |
|---|---|---|
| `admin@medialien.test` | Administrateur | Back-office complet, guichet de n'importe quel site |
| `biblio.talborjt@medialien.test` | Bibliothécaire (Talborjt) | Guichet, statistiques, import ISBN, back-office |
| `biblio.hay@medialien.test` | Bibliothécaire (Hay Mohammadi) | Idem, pour l'autre site |
| `adherent@medialien.test` | Adhérente (Salma) | 3 prêts dont 1 en retard, 2e dans la file de *Maus*, 8 MAD d'impayés |
| `adherent.bloque@medialien.test` | Adhérent bloqué | 54 MAD d'impayés : emprunts refusés |

Scénario de démonstration pas à pas (10 min) : [docs/DEMO.md](docs/DEMO.md).

## 4. Commandes utiles

Toutes se lancent depuis le dossier du projet.

| Besoin | Commande |
|---|---|
| Lancer **tous** les tests | `docker compose exec php bin/phpunit` → attendu : `OK (108 tests, 361 assertions)` |
| Compter les tests sans les lancer | `docker compose exec php sh -c "bin/phpunit --list-tests \| grep -c '^ - '"` → `108` |
| Remettre la démo à zéro **et** vérifier l'état initial | `docker compose exec php composer demo-reset` |
| Vérifier l'état de la démo sans rien modifier | `docker compose exec php bin/console app:demo:check` |
| Vérifier la cohérence des données (14 invariants) | `docker compose exec -T database mysql -umedialien -pmedialien_dev medialien < docker/mysql/check-fixtures.sql` |
| Recalculer les statistiques en SQL | `docker compose exec -T database mysql -umedialien -pmedialien_dev medialien < docker/mysql/check-stats.sql` |
| Expirer les mises de côté dépassées (cron) | `docker compose exec php bin/console app:reservations:expire` |
| Importer une liste d'ISBN | `docker compose exec php bin/console app:catalog:import-isbn fichier.csv` |
| Voir les journaux | `docker compose logs -f php` |
| Arrêter (en gardant les données) | `docker compose down` |
| **Tout effacer** et repartir d'une base vierge | `docker compose down -v` puis `docker compose up --build` |

Sous PowerShell, `<` n'existe pas : remplacer `… < fichier.sql` par `Get-Content fichier.sql -Raw | docker compose exec -T database mysql …`.

## 5. Configuration (facultative)

Les variables se règlent à deux endroits différents (liste complète : `.env.example`).

**Variables Docker**, lues par `compose.yaml` au lancement. On les passe dans l'environnement du shell (Docker Compose ne lit pas `.env.local`) :

| Variable | Rôle | Défaut |
|---|---|---|
| `HTTP_PORT` | Port de l'application sur la machine | `8080` |
| `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD` | Mots de passe MySQL (base **non exposée** hors de Docker). À choisir **avant** le premier démarrage : ils sont figés à la création du volume | valeurs de développement |
| `APP_LOAD_FIXTURES` | `1` = charger la démo si la base est vide | `1` |

Exemple (PowerShell) : `$env:HTTP_PORT='8081'; docker compose up -d`.

**Variables Symfony**, lues par l'application, dans `.env.local` :

| Variable | Rôle | Défaut |
|---|---|---|
| `OPEN_LIBRARY_CONTACT` | Contact envoyé dans le User-Agent des appels à Open Library | `contact@example.com` |

Aucun secret n'est versionné : `.env.local` est ignoré par Git, et `APP_SECRET` y est généré au premier démarrage.

## 6. Dépannage

**Port déjà utilisé** (`Bind for 0.0.0.0:8080 failed: port is already allocated`)
→ Choisir un autre port : `HTTP_PORT=8081 docker compose up -d` (PowerShell : `$env:HTTP_PORT='8081'; docker compose up -d`), puis ouvrir http://localhost:8081. MySQL n'expose aucun port : pas de conflit avec un MySQL local (XAMPP, etc.).

**`/bin/sh^M: bad interpreter` ou l'entrypoint ne démarre pas (Windows)**
→ Fins de ligne CRLF. Le dépôt force LF via `.gitattributes`, mais un clone fait avec une ancienne configuration Git peut les convertir. Réparer avec `git config core.autocrlf false`, puis `git rm --cached -r . && git reset --hard`, puis `docker compose up --build`.

**« MySQL injoignable après 60 s » ou le conteneur `php` redémarre**
→ Au tout premier lancement, MySQL initialise son volume, ce qui peut être long sur une machine lente. Relancer `docker compose up` : l'attente reprend. Vérifier avec `docker compose ps` que `database` est `healthy`.

**Page d'erreur « route … cannot be determined » (back-office) ou ancien affichage**
→ Vider le cache : `docker compose exec php bin/console cache:clear`.

**Premier affichage lent** (2 à 3 s)
→ Normal en mode développement, le temps que Symfony compile son cache. Les pages suivantes sont rapides.

**Un retour de démo est refusé (« Aucun prêt en cours »)**
→ L'étape a déjà été jouée. Relancer `docker compose exec php composer demo-reset`.

**L'import ISBN affiche « Open Library ne répond pas »**
→ Pas d'accès Internet depuis le conteneur (proxy, pare-feu) ou Open Library indisponible. Rien n'est créé ; réessayer plus tard. Les tests, eux, n'ont pas besoin du réseau.

**Moins de 108 tests exécutés**
→ Le conteneur sert sans doute une autre copie du projet. Vérifier `git log -1` dans le dossier courant et `docker compose ps`. Les commandes doivent être lancées depuis le dossier qui contient `compose.yaml`.

**Git Bash sous Windows : `docker-credential-desktop` introuvable au build**
→ Lancer `docker compose` depuis PowerShell ou l'invite de commandes.

**Repartir de zéro**
→ `docker compose down -v` efface la base et les volumes du projet. Au démarrage suivant, la démo est rechargée.
