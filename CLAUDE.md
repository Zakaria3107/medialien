# CLAUDE.md — conventions du projet MediaLien

Réseau de deux médiathèques à Agadir (Talborjt, Hay Mohammadi). PFE Challenge EMC, sujet 4.
Rendu : mercredi 2 décembre 2026, 22h00 (heure du Maroc). Dernier push visé : 21h00.

## Priorités (validées par Zakaria)
1. N1 + N2 + leurs tests. 2. Un parcours N3 démontrable par Zakaria lui-même. 3. N4 puis N5.
Si le temps manque : simplifier d'abord les outils facultatifs (PHPStan, CS-Fixer, CI, stats avancées).
- N3 n'est « complet » que si les 3 statistiques sont vérifiées : taux de rotation, plus empruntés, jamais empruntés.
- N4 n'est « complet » que si l'import ISBN à l'unité ET par lot sont vérifiés.

## Commandes (toujours via Docker)
```
docker compose up --build -d          # démarre tout (http://localhost:8080)
docker compose logs -f php            # logs de l'appli / de l'entrypoint
docker compose exec php bin/console … # console Symfony
docker compose exec php bin/phpunit   # tests
docker compose down -v                # tout arrêter ET effacer la base
```

## Git
- Petits commits, Conventional Commits en français : `feat(pret): refuse un prêt au-delà du quota`.
- Trailer : `Co-authored-by: Claude <noreply@anthropic.com>`.
- INTERDITS : rebase, amend d'un commit poussé, push --force, squash.
- Jamais de secret commité : `.env.local` est ignoré, `APP_SECRET` y est généré par l'entrypoint.

## Code
- PHP 8.3, `declare(strict_types=1)`, typage complet, attributs Doctrine.
- Statuts = enums PHP. Logique métier dans `src/Service/*Service.php`, contrôleurs fins. Pas de Workflow, pas de CQRS.
- Montants en centimes (int). Dates `DateTimeImmutable`, fuseau `Africa/Casablanca`.
- Temps via `Symfony\Component\Clock\ClockInterface` (jamais `new \DateTimeImmutable()` dans le métier) → `MockClock` en test.
- Sécurité : `#[IsGranted]`, `LoanVoter`, CSRF, login rate-limité, données de démo 100 % fictives.
- Ne jamais supprimer ni affaiblir un test pour le faire passer.

## Règles métier clés (détail et justification : docs/DECISIONS.md)
- Pénalité de retard : 2 MAD/jour (200 centimes), plafonnée à 30 MAD (3000 centimes) par prêt.
- Réservation : critère = disponibilité sur le **site de retrait**. Dispo seulement sur l'autre site → réservation servie par transfert, dans le respect de la file.
- File d'attente **commune aux deux sites** pour une même œuvre, ordonnée par `createdAt`.

## Tests imposés pour ReservationService (phase 2)
1. Exemplaire dispo seulement sur l'autre site → réservation acceptée + transfert créé + file respectée.
2. Transfert sans file : B retire à Talborjt, seul exemplaire dispo à Hay Mohammadi → réservation acceptée, exemplaire affecté à B, transfert vers Talborjt.
3. Priorité entre sites : tout est emprunté ; A réserve (retrait Talborjt), puis B (retrait Hay Mohammadi) ; un exemplaire est rendu à Hay Mohammadi → affecté à A, transfert vers Talborjt, B reste `waiting` sans exemplaire.

## Journal IA
Hors dépôt : `../medialien-ai-traces/JOURNAL.md`. Distinguer « vérifié par Claude » et « vérifié par Zakaria ».
La préparation d'entretien reste hors dépôt (`../medialien-ai-traces/ENTRETIEN.md`).
