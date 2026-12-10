#!/usr/bin/env bash
# Atualiza a produção com o que está no GitHub (branch main).
# Uso, no servidor:  cd /var/www/ofertas && bash deploy.sh
set -euo pipefail
cd "$(dirname "$0")"

echo "==> Modo manutenção"
php artisan down --retry=15 || true

echo "==> Código novo"
git pull --ff-only origin main

echo "==> Dependências"
composer install --no-dev --optimize-autoloader --no-interaction

echo "==> Banco"
php artisan migrate --force

echo "==> Caches"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "==> Permissões"
mkdir -p public/uploads/brand
chown -R www-data:www-data storage bootstrap/cache public/uploads
chmod -R ug+rwX storage bootstrap/cache public/uploads

echo "==> Fila: reinicia os workers para carregarem o código novo"
php artisan queue:restart

php artisan up
echo "==> Pronto"
