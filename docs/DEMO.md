# Scénario de démonstration (≈ 10 min)

Données de démo **identiques à chaque rechargement, quel que soit le jour** : graine fixe, dates calculées en jours depuis « aujourd'hui à 0 h », sans dépendre de l'heure ni des changements d'heure (vérifié par `tests/Fixtures/DemoDataTest.php` sur 3 dates différentes). Les dates affichées glissent avec le jour ; les personnes, les exemplaires et l'ordre des files restent les mêmes.

## Avant chaque répétition : une seule commande

```
docker compose exec php composer demo-reset
```

Elle recharge les données de démo **puis vérifie** les 7 points de départ ci-dessous (`app:demo:check`). Tout doit être ✔ et se terminer par « Base prête pour la démonstration ».
Pour savoir où on en est **sans rien modifier** : `docker compose exec php bin/console app:demo:check`.

> Le scénario modifie la base : un exemplaire rendu ne peut pas être rendu une seconde fois (« Aucun prêt en cours »). Si une étape a été jouée, ou à moitié, on relance `demo-reset` et on recommence depuis le début.

Mot de passe de tous les comptes : `demo1234`.

## 1. L'adhérente — `adherent@medialien.test` (Salma, carte ML-00001, Talborjt)

1. **Mon espace** (`/mon-espace`) :
   - 3 prêts. *La Nuit sacrée* (`ML10000010`) est **en retard** (en rouge, « Non prolongeable ») ; les deux autres ont un bouton **Prolonger**.
   - 1 réservation : *Maus — l'intégrale*, retrait à Talborjt, **n°2 dans la file**.
   - Pénalités : 8 MAD impayés (sous le seuil de 50 MAD, elle peut encore emprunter).
2. Cliquer **Prolonger** sur *La Civilisation, ma Mère !…* : nouvelle échéance = aujourd'hui + 21 jours, puis « Non prolongeable » (formule Standard : 1 prolongation).
3. **Catalogue** : chercher « Maus » (avec « Tous les types » / « Les deux médiathèques ») → « tous empruntés ou réservés », 2 personnes en file.

## 2. Le guichet de Talborjt — `biblio.talborjt@medialien.test`

1. Ouvrir **Guichet** (Talborjt).
2. **Retour** `ML10000348` (*Maus*). Consigne attendue :
   > À envoyer à Hay Mohammadi : réservé par Kenza Sqalli.

   **Priorité entre sites** : Kenza Sqalli (Hay Mohammadi) a réservé *avant* Salma (Talborjt). Le livre part donc à Hay, même s'il a été rendu à Talborjt (DECISIONS Q2, file commune).
   *Maus* apparaît **en haut** de « À envoyer (navette) », la liste étant triée du plus récent au plus ancien.
3. **Retour** `ML10000010` (*La Nuit sacrée*, prêt de Salma) : 6 jours de retard → **pénalité de 12 MAD**, « À remettre en rayon ».
4. **Prêt** : carte `ML-00002` + code-barres `ML10000010` → **refusé** : « Pénalités impayées : 54,00 MAD (au-delà de 50 MAD…) ».
5. **Prêt** : carte `ML-00001` + `ML10000010` → accepté, échéance dans 21 jours.

## 3. Le guichet de Hay Mohammadi — `biblio.hay@medialien.test`

1. À l'ouverture du guichet, l'encart jaune **« Délais dépassés aujourd'hui »** indique que la mise de côté de *Vol de nuit* (Kenza Tazi, ML-00087) **a expiré automatiquement** et que l'exemplaire est passé au suivant (DECISIONS D20). L'encart reste affiché toute la journée, même après d'autres opérations.
2. « À réceptionner » : *Maus* (de Talborjt, motif Réservation) → **Réceptionner**. Consigne attendue :
   > À mettre de côté pour Kenza Sqalli (carte ML-00020) jusqu'au <aujourd'hui + 5 jours>.
3. Retour dans l'espace de Salma : *Maus* est maintenant **n°1** dans la file.

## 4. Statistiques — n'importe quel bibliothécaire

`/statistiques` : taux de rotation par type × site, top 10, œuvres jamais empruntées, retards. Recalcul indépendant en SQL :

```
docker compose exec -T database mysql -umedialien -pmedialien_dev medialien < docker/mysql/check-stats.sql
```

## 5. Import par ISBN (Open Library) — `biblio.talborjt@medialien.test`

1. **Guichet → « Créer des fiches par ISBN »**, à l'unité : `978-2-07-036002-4` → **Voir l'aperçu** (rien n'est enregistré) : *L’étranger*, Albert Camus, Gallimard, 1972. Message : « Nouvelle édition de l'œuvre existante « L'Étranger » ». → **Créer la fiche** : la fiche *L'Étranger* a maintenant 2 éditions.
2. Refaire l'aperçu du même ISBN → « Déjà au catalogue (identique) » : l'import ne modifie jamais une fiche existante.
3. **Par lot** : coller 10 ISBN (un par ligne), par exemple :
   ```
   9782070360024
   2-07-036042-3
   9780141036144
   9780547928227
   9780062315007
   9780439708180
   9780061120084
   9782253004226
   9782070360025
   978-0-14-103614-4
   ```
   Récapitulatif attendu (vérifié par Zakaria le 01/12, après l'étape 1) :
   - **1 déjà au catalogue (identique)** : L'Étranger ;
   - **2 créés** : *La Peste* et *Germinal*, rattachés automatiquement aux œuvres existantes (même titre, même auteur) ;
   - **5 « À vérifier »** : *Nineteen eighty-four*, *The Hobbit*, *The Alchemist*, *Harry Potter…*, *To Kill a Mockingbird*. Ce sont des éditions anglaises dont l'auteur a déjà une œuvre au catalogue sous un autre titre (traduction ?). **Rien n'est créé** pour ces lignes tant que le bibliothécaire n'a pas choisi (DECISIONS D22) ;
   - **1 ISBN invalide** (clé fausse) ;
   - **1 en double**.
4. **Choisir → Rattacher** : sur la ligne *The Hobbit*, cliquer **Choisir**. L'aperçu propose « Rattacher à cette œuvre : « Le Hobbit » (J. R. R. Tolkien) » ou « Créer une nouvelle œuvre », sans choix coché par défaut. Choisir **Rattacher**, puis **Valider mon choix et créer l'édition** : la fiche *Le Hobbit* compte maintenant **2 éditions**, et aucune œuvre « The Hobbit » n'a été créée (vérifié par Zakaria).
5. En console : `docker compose exec php bin/console app:catalog:import-isbn fichier.csv`.

Nécessite un accès Internet. Une panne d'Open Library affiche un message et ne crée rien.

## 6. Back-office — `admin@medialien.test`

`/admin` : *Astérix le Gaulois* → Goscinny (scénariste) et Uderzo (dessinateur) ; *1984* → deux éditions, deux traducteurs. La circulation est en lecture seule.

---

Vérifier la file d'une œuvre en SQL (outil d'enquête) :

```
docker compose exec -T database mysql -umedialien -pmedialien_dev medialien --table < docker/mysql/queue-of-work.sql
```
