#!/bin/sh
# Prépare l'application au démarrage du conteneur, puis lance le serveur.
set -e

if [ "$1" = 'frankenphp' ]; then
    # 1. APP_SECRET : jamais commité, généré localement au premier démarrage.
    if [ -z "$APP_SECRET" ] && ! grep -qs '^APP_SECRET=.' .env.local; then
        echo "APP_SECRET=$(php -r 'echo bin2hex(random_bytes(16));')" >> .env.local
        echo "[entrypoint] APP_SECRET généré dans .env.local"
    fi

    # 2. Dépendances (rapide si déjà à jour ; nécessaire car vendor/ est un volume).
    composer install --prefer-dist --no-progress --no-interaction

    # 3. Attendre MySQL (le healthcheck de compose le garantit déjà, ceinture + bretelles).
    echo "[entrypoint] Attente de MySQL..."
    tries=0
    until php bin/console dbal:run-sql -q "SELECT 1" >/dev/null 2>&1; do
        tries=$((tries + 1))
        if [ "$tries" -ge 30 ]; then
            echo "[entrypoint] MySQL injoignable après 60 s" >&2
            php bin/console dbal:run-sql "SELECT 1" || true
            exit 1
        fi
        sleep 2
    done

    # 4. Base + migrations.
    php bin/console doctrine:database:create --if-not-exists --no-interaction
    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

    # 4 bis. Base de test (medialien_test) à jour, pour que « bin/phpunit » marche directement.
    if [ "${APP_ENV:-dev}" = "dev" ]; then
        composer test-db --quiet || echo "[entrypoint] Base de test non préparée (voir composer test-db)" >&2
    fi

    # 4 ter. Réservations prêtes non retirées à temps → au suivant de la file (aussi fait à l'ouverture du guichet).
    #       AVANT les fixtures : sur une base neuve, la démo garde sa mise de côté dépassée (docs/DEMO.md, étape 2.1).
    php bin/console app:reservations:expire --no-interaction || true

    # 5. Données de démo : seulement si demandé ET base vide (jamais d'écrasement).
    if [ "${APP_LOAD_FIXTURES:-0}" = "1" ] && php bin/console list --raw | grep -q '^doctrine:fixtures:load'; then
        if php bin/console app:database:is-empty >/dev/null 2>&1; then
            echo "[entrypoint] Base vide : chargement des fixtures..."
            php bin/console doctrine:fixtures:load --no-interaction
        else
            echo "[entrypoint] Base déjà peuplée : fixtures ignorées."
        fi
    fi

    echo "[entrypoint] Prêt : http://localhost:${HTTP_PORT:-8080}"
fi

exec docker-php-entrypoint "$@"
