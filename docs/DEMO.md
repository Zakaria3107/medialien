# Scénario de démonstration (≈ 10 min)

Données de démo **identiques à chaque rechargement** : graine fixe, et dates calculées depuis « aujourd'hui à 0 h » (testé dans `tests/Fixtures/DemoDataTest.php`). Les dates affichées glissent avec le jour, mais les personnes, les exemplaires et l'ordre des files restent les mêmes.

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

1. Ouvrir **Guichet** : un bandeau annonce qu'une mise de côté au délai dépassé (*Le Bonheur conjugal*, Brahim Zerouali) **a expiré automatiquement** et que l'exemplaire est passé au suivant (DECISIONS D20).
2. **Retour** `ML10000348` (*Maus*). Consigne attendue :
   > À envoyer à Hay Mohammadi : réservé par Kenza Ait Baha.

   **Priorité entre sites** : Kenza (Hay Mohammadi) a réservé *avant* Salma (Talborjt). Le livre part donc à Hay, même s'il a été rendu à Talborjt (DECISIONS Q2, file commune).
3. **Retour** `ML10000010` (*La Nuit sacrée*, prêt de Salma) : 6 jours de retard → **pénalité de 12 MAD**, « À remettre en rayon ».
4. **Prêt** : carte `ML-00002` + code-barres `ML10000010` → **refusé** : « Pénalités impayées : 54,00 MAD (au-delà de 50 MAD…) ».
5. **Prêt** : carte `ML-00001` + `ML10000010` → accepté, échéance dans 21 jours.

## 3. Le guichet de Hay Mohammadi — `biblio.hay@medialien.test`

1. « À réceptionner » : *Maus* (de Talborjt, motif Réservation) → **Réceptionner**. Consigne attendue :
   > À mettre de côté pour Kenza Ait Baha (carte ML-00070) jusqu'au <aujourd'hui + 5 jours>.
2. Retour dans l'espace de Salma : *Maus* est maintenant **n°1** dans la file.

## 4. Statistiques — n'importe quel bibliothécaire

`/statistiques` : taux de rotation par type × site, top 10, œuvres jamais empruntées, retards. Recalcul indépendant en SQL :

```
docker compose exec -T database mysql -umedialien -pmedialien_dev medialien < docker/mysql/check-stats.sql
```

## 5. Back-office — `admin@medialien.test`

`/admin` : *Astérix le Gaulois* → Goscinny (scénariste) et Uderzo (dessinateur) ; *1984* → deux éditions, deux traducteurs. La circulation est en lecture seule.

---

Vérifier la file d'une œuvre en SQL (outil d'enquête) :

```
docker compose exec -T database mysql -umedialien -pmedialien_dev medialien --table < docker/mysql/queue-of-work.sql
```
