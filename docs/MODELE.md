# Modèle de données — MediaLien

14 entités Doctrine (`src/Entity`), statuts en enums PHP (`src/Enum`), 3 migrations (`migrations/`).

## Diagramme

```mermaid
erDiagram
    SITE ||--o{ COPY : "possède (homeSite)"
    SITE ||--o{ COPY : "héberge (currentSite)"
    WORK ||--|{ EDITION : "est publiée en"
    EDITION ||--o{ COPY : "existe en"
    WORK ||--o{ WORK_CONTRIBUTOR : ""
    CONTRIBUTOR ||--o{ WORK_CONTRIBUTOR : "auteur, scénariste, dessinateur, réalisateur"
    EDITION ||--o{ EDITION_CONTRIBUTOR : ""
    CONTRIBUTOR ||--o{ EDITION_CONTRIBUTOR : "traducteur, illustrateur, préfacier"

    APP_USER ||--o| MEMBER : "fiche adhérent"
    PLAN ||--o{ MEMBER : "formule"
    SITE ||--o{ MEMBER : "site de rattachement"
    SITE ||--o{ APP_USER : "guichet (bibliothécaire)"

    COPY ||--o{ LOAN : "prêté"
    MEMBER ||--o{ LOAN : "emprunte"
    WORK ||--o{ RESERVATION : "réservée"
    MEMBER ||--o{ RESERVATION : "réserve"
    COPY |o--o{ RESERVATION : "affecté à"
    COPY ||--o{ TRANSFER : "circule"
    RESERVATION |o--o{ TRANSFER : "servie par"
    MEMBER ||--o{ FINE : "doit"
    LOAN |o--o{ FINE : "génère"

    WORK {
        string title
        enum type "book | comic | dvd"
        string originalLanguage
        int year
    }
    EDITION {
        string isbn UK "13 chiffres, null pour un DVD"
        string publisher
        int year
        int pageCount
        int durationMinutes
        int replacementPriceCents
        enum source "manual | open_library"
        datetime importedAt
        bool incomplete
    }
    COPY {
        string barcode UK
        enum status "available | on_loan | on_hold | in_transit | lost | damaged | withdrawn"
    }
    PLAN {
        string name UK
        int maxLoans
        int loanDays
        int maxRenewals
        int maxReservations
        int annualPriceCents
        int dailyFineCents
    }
    MEMBER {
        string cardNumber UK
        date subscriptionStart
        date subscriptionEnd
    }
    APP_USER {
        string email UK
        json roles
        string password "haché"
    }
    LOAN {
        datetime loanedAt
        datetime dueAt
        datetime returnedAt "null = en cours"
        int renewCount
    }
    RESERVATION {
        enum status "waiting | ready | fulfilled | cancelled | expired"
        datetime createdAt "ordre de la file"
        datetime holdUntil
    }
    TRANSFER {
        enum reason "reservation | return_to_home"
        enum status "in_transit | received"
    }
    FINE {
        enum type "late | lost | damaged"
        int amountCents
        enum status "unpaid | paid | waived"
    }
```

## Les choix, et pourquoi

### Œuvre → Édition → Exemplaire (FRBR simplifié)
- **Work** : le contenu (« L'Étranger »). **Edition** : une publication précise (ISBN, éditeur, traducteur). **Copy** : l'objet physique, avec un code-barres et un site.
- On **réserve une œuvre**, pas une édition : l'adhérent veut lire le roman, n'importe quel exemplaire de n'importe quelle édition le sert. Sans ce découpage, deux éditions du même roman auraient deux files d'attente séparées.
- Une adaptation (le film *L'Étranger* de Visconti) est une **autre œuvre** : contenu différent, autre créateur, et on ne veut pas qu'un DVD serve une réservation de roman.

### Contributeurs à deux niveaux, avec rôle et position
- `WorkContributor` porte ce qui ne change pas d'une édition à l'autre : auteur(s), scénariste et dessinateur d'une BD, réalisateur(s) d'un film.
- `EditionContributor` porte ce qui dépend de l'édition : **traducteur**, illustrateur, préfacier. *1984* a deux éditions Folio avec deux traducteurs différents (Audiberti, Kamoun).
- `position` garde l'ordre des co-auteurs (Goscinny puis Uderzo). Une contrainte unique `(œuvre, contributeur, rôle)` empêche les doublons.
- **Écart par rapport au cahier des charges initial** : il plaçait « illustrateur » uniquement au niveau édition. Pour une BD, le dessinateur est co-créateur de l'œuvre : d'où le rôle `artist` au niveau **œuvre**. `illustrator` reste au niveau édition pour l'illustrateur d'une réédition.

### Deux sites par exemplaire : `homeSite` et `currentSite`
- `homeSite` = site propriétaire (inventaire, statistiques par site). `currentSite` = où se trouve l'objet en ce moment.
- Un retour sur l'autre site crée un `Transfer` de raison `return_to_home`. Pendant un transfert, `currentSite` reste le site de départ et passe au site d'arrivée à la réception.

### File d'attente sans table dédiée
- La file d'une œuvre, ce sont ses réservations `waiting` triées par `createdAt` puis `id`. Elle est **commune aux deux sites** (DECISIONS Q2). L'index `(work_id, status, created_at)` rend cette requête rapide.
- `assignedCopy` indique l'exemplaire réservé au premier de la file (en transit, puis mis de côté).

### Montants en centimes (`int`), jamais de `float`
- `0.1 + 0.2 != 0.3` en virgule flottante. Avec des centimes entiers, `30 MAD = 3000` est exact et les sommes d'amendes ne dérivent pas. L'affichage divise par 100 (`MoneyField` dans EasyAdmin).

### Statuts en enums PHP
- `CopyStatus::OnLoan` plutôt que la chaîne `'on_loan'` : une faute de frappe devient une erreur de compilation, et `label()` donne le libellé français. En base, c'est une simple colonne texte (lisible en SQL).

### Contraintes en base, pas seulement dans le code
- Uniques : ISBN (NULL autorisé plusieurs fois pour les DVD), code-barres, n° de carte, email, nom de site/formule, `(œuvre, contributeur, rôle)`.
- Clés étrangères partout, `ON DELETE CASCADE` uniquement sur les tables de liaison des contributeurs.
- Index utiles : statut des exemplaires, prêts en cours par adhérent `(member_id, returned_at)` et par exemplaire, échéances, file de réservation, transferts par statut et site d'arrivée, pénalités par adhérent et statut.
- Le « un seul prêt en cours par exemplaire » n'est **pas** une contrainte SQL (MySQL n'a pas d'index unique partiel). Il est garanti par un verrou `PESSIMISTIC_WRITE` dans `LoanService` (phase 2) et vérifié sur les données de démo par `docker/mysql/check-fixtures.sql`.

### Entités sans argument de constructeur
- EasyAdmin instancie les entités avec `new Entity()`. Les champs obligatoires sont donc protégés par des contraintes `Assert\NotNull`/`NotBlank` (formulaires) et `nullable: false` (base). Le code métier utilise des constructeurs nommés (`Loan::create(...)`, `Copy::create(...)`) qui exigent tout.

## Données de démonstration

`src/DataFixtures/` : 174 œuvres réelles saisies en dur (aucun appel réseau), 187 éditions, 422 exemplaires, 120 adhérents fictifs, ~615 prêts passés, 80 en cours dont 16 en retard, files d'attente, réservations prêtes et en transfert, pénalités, 3 exemplaires perdus et 2 abîmés, ~28 œuvres jamais empruntées.
- Titres, auteurs et années sont réels. **Éditeurs et années d'édition sont plausibles mais non vérifiés un par un. Les ISBN sont fictifs** (préfixe 979-10-99, clé de contrôle valide) : ils ne doivent pas être confondus avec de vrais ISBN, d'où l'import Open Library de la phase 4.
- Personnes : prénoms et noms courants combinés au hasard, emails en `@exemple.test` (domaine réservé, non routable).
- Cohérence vérifiée par `docker/mysql/check-fixtures.sql` (14 invariants, tous à 0) :

```
docker compose exec -T database mysql -umedialien -pmedialien_dev medialien < docker/mysql/check-fixtures.sql
```
