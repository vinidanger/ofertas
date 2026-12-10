# Deploy em produção (VPS Ubuntu + Nginx)

Servidor: `arcn` · Pasta: `/var/www/ofertas` · Domínio: `ofertasml.arcn.com.br` (atrás do Cloudflare).
Rode os comandos como root (ou com `sudo`).

## 1. Pacotes (pule o que o servidor já tiver)

```bash
php -v          # precisa de 8.2 ou mais
composer -V
mysql --version
nginx -v
```

Faltando algo:

```bash
apt update
apt install -y nginx mysql-server supervisor git unzip \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-bcmath php8.3-intl php8.3-gd
# Composer
curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer
```

> Se o servidor já usa outra versão do PHP (ex.: 8.2), troque `php8.3` por ela em todos os comandos e no Nginx.

## 2. Banco de dados

```bash
mysql -u root -p
```

```sql
CREATE DATABASE ofertas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'ofertas'@'localhost' IDENTIFIED BY 'TROQUE-POR-UMA-SENHA-FORTE';
GRANT ALL PRIVILEGES ON ofertas.* TO 'ofertas'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

## 3. Código

Repositório privado: crie uma chave de deploy no servidor e cadastre no GitHub
(repositório → Settings → Deploy keys → Add deploy key, só leitura).

```bash
ssh-keygen -t ed25519 -f ~/.ssh/ofertas_deploy -N ""
cat ~/.ssh/ofertas_deploy.pub        # copie e cole no GitHub
cat >> ~/.ssh/config <<'EOF'
Host github-ofertas
    HostName github.com
    User git
    IdentityFile ~/.ssh/ofertas_deploy
EOF

cd /var/www
git clone git@github-ofertas:vinidanger/ofertas.git
cd ofertas
composer install --no-dev --optimize-autoloader
```

## 4. `.env` de produção

```bash
cp .env.example .env
nano .env
```

Ajuste:

```dotenv
APP_NAME="Ofertas"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://ofertasml.arcn.com.br
APP_LOCALE=pt_BR

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ofertas
DB_USERNAME=ofertas
DB_PASSWORD=A-SENHA-DO-PASSO-2

SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
DB_QUEUE_RETRY_AFTER=960

ADMIN_NAME="Seu nome"
ADMIN_EMAIL=seu-email-de-login@exemplo.com
```

Depois:

```bash
php artisan key:generate
php artisan migrate --force
php artisan db:seed --force          # cria planos, modelos e o admin
grep ADMIN_PASSWORD .env             # senha gerada para o admin: guarde e troque no 1º acesso
```

## 5. Permissões

```bash
mkdir -p public/uploads/brand
chown -R www-data:www-data storage bootstrap/cache public/uploads
chmod -R ug+rwX storage bootstrap/cache public/uploads
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

## 6. Nginx

```bash
nano /etc/nginx/sites-available/ofertas
```

```nginx
server {
    listen 80;
    server_name ofertasml.arcn.com.br;
    root /var/www/ofertas/public;
    index index.php;
    client_max_body_size 10M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }

    location ~ /\.(?!well-known) { deny all; }
}
```

```bash
ln -s /etc/nginx/sites-available/ofertas /etc/nginx/sites-enabled/
nginx -t && systemctl reload nginx
```

**HTTPS:** o domínio passa pelo Cloudflare. Escolha um:
- Cloudflare em **Full (strict)** + certificado de origem do Cloudflare no Nginx (SSL/TLS → Origin Server → Create Certificate, depois `listen 443 ssl;` com `ssl_certificate`/`ssl_certificate_key`), ou
- `apt install certbot python3-certbot-nginx && certbot --nginx -d ofertasml.arcn.com.br` (com o proxy do Cloudflare ligado, use o modo **Full**).

No DNS do Cloudflare, o registro `ofertasml` tem que apontar para `187.110.160.9`.

O sistema já confia no proxy (`trustProxies` em `bootstrap/app.php`), então os links saem com `https` mesmo atrás do Cloudflare.

## 7. Fila (Supervisor) — obrigatório

Sem isso nada é coletado nem enviado.

```bash
nano /etc/supervisor/conf.d/ofertas-worker.conf
```

```ini
[program:ofertas-worker]
command=php /var/www/ofertas/artisan queue:work --sleep=3 --tries=3 --timeout=900 --max-time=3600
user=www-data
numprocs=1
autostart=true
autorestart=true
stopwaitsecs=910
redirect_stderr=true
stdout_logfile=/var/www/ofertas/storage/logs/worker.log
```

```bash
supervisorctl reread && supervisorctl update && supervisorctl status
```

## 8. Agendador (cron) — obrigatório

```bash
crontab -u www-data -e
```

```cron
* * * * * cd /var/www/ofertas && php artisan schedule:run >> /dev/null 2>&1
```

## 9. Conferir

- Abra `https://ofertasml.arcn.com.br` → landing nova.
- Entre com o `ADMIN_EMAIL` e a senha do passo 4 → **ADM → Sistema** deve mostrar agendador e fila funcionando.
- Reconfigure pelo painel o que estava só no seu computador: API do WhatsApp, credenciais da Shopee, Mercado Pago, marca/logo e a aplicação do Mercado Livre (URI de redirect `https://ofertasml.arcn.com.br/admin/ml/callback`).

## Atualizações futuras

No seu PC: `git push`. No servidor:

```bash
cd /var/www/ofertas && bash deploy.sh
```
