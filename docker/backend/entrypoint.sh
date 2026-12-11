#!/bin/sh
set -e

# Ensure storage and bootstrap/cache are writable by www-data
chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache 2>/dev/null || true
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache 2>/dev/null || true

# Fall back to local backend/.env only when APP_KEY is not injected via environment
if [ -z "${APP_KEY}" ]; then
    if [ ! -f /var/www/html/.env ]; then
        echo "📋 Criando .env a partir do .env.example..."
        cp /var/www/html/.env.example /var/www/html/.env
    fi

    php artisan key:generate --force --no-interaction || true
fi

# Instalar ou atualizar dependências PHP caso vendor esteja vazio ou composer.lock tenha mudado
LOCK_HASH=""
if [ -f /var/www/html/composer.lock ]; then
    LOCK_HASH=$(sha256sum /var/www/html/composer.lock | awk '{print $1}')
fi
CURRENT_HASH=""
if [ -f /var/www/html/vendor/.composer.lock.sha256 ]; then
    CURRENT_HASH=$(cat /var/www/html/vendor/.composer.lock.sha256 2>/dev/null || true)
fi

if [ ! -f /var/www/html/vendor/autoload.php ] || { [ -n "$LOCK_HASH" ] && [ "$LOCK_HASH" != "$CURRENT_HASH" ]; }; then
    echo "📦 Sincronizando dependências PHP (composer install)..."
    cd /var/www/html && composer install --no-interaction --prefer-dist \
        --optimize-autoloader && echo "$LOCK_HASH" > /var/www/html/vendor/.composer.lock.sha256 || echo "⚠️ composer install falhou"
fi

# Wait for PostgreSQL to be fully ready before running migrations
echo "⏳ Aguardando banco de dados PostgreSQL estar pronto..."
MAX_TRIES=30
COUNT=0

until php -r '
try {
    $host = getenv("DB_HOST") ?: "postgres";
    $port = getenv("DB_PORT") ?: "5432";
    $db = getenv("DB_DATABASE") ?: "conta_na_massa";
    $user = getenv("DB_USERNAME") ?: "postgres";
    $pass = getenv("DB_PASSWORD") ?: "secret";
    $pdo = new PDO("pgsql:host={$host};port={$port};dbname={$db}", $user, $pass, [PDO::ATTR_TIMEOUT => 3]);
    exit(0);
} catch (Exception $e) {
    exit(1);
}
' 2>/dev/null; do
    COUNT=$((COUNT+1))
    if [ $COUNT -ge $MAX_TRIES ]; then
        echo "⚠️ Não foi possível conectar ao banco após várias tentativas. Continuando..."
        break
    fi
    echo "Aguardando PostgreSQL inicializar ($COUNT/$MAX_TRIES)..."
    sleep 2
done

echo "✅ Conexão com banco de dados estabelecida! Executando migrations..."
php artisan migrate --force --no-interaction || true

# Build de assets frontend se necessário
if [ "${APP_BUILD_ASSETS}" = "true" ] || [ "${APP_ENV}" = "production" ]; then
    if [ ! -f /var/www/html/public/build/manifest.json ]; then
        echo "🏗️ Buildando assets frontend..."
        cd /var/www/html && npm run build || echo "⚠️ Build de assets falhou"
    else
        echo "✅ Assets já buildados, pulando npm run build"
    fi
fi

echo "🚀 Iniciando servidor backend do Conta na Massa..."
exec "$@"
