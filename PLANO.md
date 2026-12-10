# Ofertas — SaaS de automação de ofertas afiliadas

> Planejamento revisado em 2026-11-23 (versão SaaS). Projeto ainda **não criado**.
> Lojas: **Mercado Livre + Shopee**. Canal: **WhatsApp (API própria do dono)**.

---

## 1. Visão

Um SaaS onde cada cliente (afiliado) conecta:
- a **sua** conta de afiliado Shopee e Mercado Livre,
- o **seu** número de WhatsApp,
- os **seus** grupos,

e o sistema faz sozinho: **capturar ofertas → filtrar → gerar link de afiliado DO CLIENTE → enviar nos grupos DO CLIENTE**.

O cliente paga uma **mensalidade** por plano. O **ADM (você)** gerencia clientes, planos, cobranças e a saúde do sistema.
Você também terá uma **conta de cliente comum** com plano **vitalício** (nunca expira) — usa o produto igual a qualquer cliente.

```
                    ┌──────────── PLATAFORMA (compartilhado) ────────────┐
                    │  Coletores Shopee/ML → Catálogo global de produtos │
                    │  + histórico de preços + score de oferta           │
                    └──────────────────────┬─────────────────────────────┘
                                           │ (cada cliente "assina" o catálogo com seus filtros)
          ┌────────────────────────────────┼────────────────────────────────┐
   ┌──────▼──────┐                  ┌──────▼──────┐                  ┌──────▼──────┐
   │  Cliente A  │                  │  Cliente B  │                  │ Você (vital)│
   │ link afil A │                  │ link afil B │                  │ link afil V │
   │ WhatsApp A  │                  │ WhatsApp B  │                  │ WhatsApp V  │
   │ grupos A    │                  │ grupos B    │                  │ grupos V    │
   └─────────────┘                  └─────────────┘                  └─────────────┘
```

**Decisão-chave:** a **coleta é global** (o sistema busca ofertas UMA vez para todos) e só o **link de afiliado e o envio são por cliente**. Isso economiza requisições na Shopee/ML, reduz risco de bloqueio e escala para muitos clientes.

---

## 2. Stack

| Item | Escolha |
|---|---|
| Framework | Laravel 12 (PHP 8.2) |
| Banco | MySQL 8.4 — database `ofertas` |
| Multi-tenant | **Banco único + coluna `account_id`** com Global Scope (sem pacote; simples e suficiente) |
| Fila | dev: `database` · produção: **Redis + Horizon** (filas separadas por tipo) |
| Agendador | `schedule:run` (Agendador do Windows no dev / cron na VPS) |
| Cobrança | **Mercado Pago** — cartão recorrente (Preapproval) + Pix mensal avulso — gateway atrás de interface, trocável |
| Painéis | Blade + Bootstrap 5 — **/admin** (ADM) e **/app** (cliente) |
| Landing/checkout | Blade público: página de vendas + planos + cadastro |
| Plano B ML | Playwright (Node) — só se a sessão por cookie quebrar |
| Fase futura | Extensão Chrome para capturar cookie do ML com 1 clique |

```powershell
cd C:\laragon\www; composer create-project laravel/laravel ofertas
```

---

## 3. Papéis e acessos

| Papel | Onde | O que faz |
|---|---|---|
| **Super Admin** (você) | `/admin` | clientes, planos, assinaturas, cupons, cobranças, saúde das coletas, logs, impersonar cliente, avisos globais |
| **Dono da conta** (cliente) | `/app` | conecta lojas e WhatsApp, grupos, filtros, aprova ofertas, templates, relatórios, assinatura |
| **Membro** (fase 3) | `/app` | operador convidado pelo dono (aprovar/editar ofertas) |

- `users.is_super_admin` separa o ADM. Um mesmo usuário (você) pode ser super admin **e** dono de uma conta cliente — o login leva ao `/app`, e o menu mostra "Painel ADM".
- **Impersonar:** ADM entra na conta do cliente para suporte (logado em `admin_audit_logs`).

---

## 4. Multi-tenant (isolamento)

- Toda tabela "do cliente" tem `account_id`.
- Trait `BelongsToAccount` → Global Scope `where account_id = current_account()` + preenche `account_id` ao criar.
- Middleware `ResolveAccount` define a conta atual pela sessão (`/app`).
- Jobs recebem `account_id` explícito (fila não tem sessão).
- Tabelas **globais** (sem `account_id`): `products`, `price_history`, `catalog_offers`, `plans`, `stores`.
- Teste automatizado obrigatório: "cliente A não enxerga nada do cliente B" em cada model.

---

## 5. Planos, limites e assinatura

### 5.1 Plano (exemplo — valores você define)

| Recurso | Starter | Pro | Ultra | Vitalício (interno) |
|---|---|---|---|---|
| Preço/mês | R$ 49 | R$ 99 | R$ 199 | — |
| Lojas | Shopee **ou** ML | Shopee + ML | Shopee + ML | todas |
| Números WhatsApp | 1 | 1 | 3 | ilimitado |
| Grupos | 2 | 10 | 50 | ilimitado |
| Envios/dia (total) | 100 | 500 | 2.000 | ilimitado |
| Envio automático (sem aprovação) | ❌ | ✅ | ✅ | ✅ |
| Templates personalizados | 1 | 5 | ilimitado | ilimitado |
| Watchlist (produtos vigiados) | 20 | 200 | 1.000 | ilimitado |
| Relatório de conversão | ❌ | ✅ | ✅ | ✅ |
| Membros na conta | 1 | 2 | 5 | ilimitado |

Limites ficam em **colunas/JSON do plano** (`plans.limits`), não no código — você muda pelo ADM sem deploy.
`null` = ilimitado.

### 5.2 Ciclo da assinatura

```
trial (7 dias) → active → past_due (carência 3 dias) → suspended → canceled
                    ↑______________ pagamento confirmado ________|
```

- **Vitalício:** `subscriptions.is_lifetime = true`, `ends_at = null`, sem cobrança no gateway. ADM pode dar vitalício/cortesia a qualquer conta (você, parceiros, influenciadores).
- **Trial:** sem cartão, 7 dias, limites do Pro.
- **Suspensa:** login funciona, mas **coletas/envios param** e aparece banner "regularize". Dados preservados 30 dias após cancelamento.
- **Upgrade/downgrade:** troca na hora; downgrade com excesso (ex.: 10 grupos no Starter) → grupos excedentes ficam pausados, cliente escolhe quais manter.
- **Cupons:** % ou valor fixo, N meses, limite de usos.
- **Afiliados do SaaS** (fase 3): cliente indica outro e ganha desconto/comissão.

### 5.3 Cobrança (Mercado Pago)
- Interface `BillingGateway` (`checkout`, `cancel`, `handleWebhook`) → `MercadoPagoGateway`.
- **Cartão (recorrente automático):** API de Assinaturas `POST /preapproval` (sem plano associado, `auto_recurring` mensal em BRL) → cliente paga no `init_point` do MP → MP cobra todo mês sozinho.
- **Pix (mensal avulso):** Preapproval do MP não aceita Pix recorrente, então o sistema gera um `POST /v1/payments` com `payment_method_id=pix` a cada ciclo (fatura com QR Code + copia-e-cola), enviado ao cliente 3 dias antes do vencimento.
- **Webhook** `/webhooks/mercadopago` (tópicos `payment`, `subscription_preapproval`, `subscription_authorized_payment`), validado pela assinatura `x-signature` (HMAC com o secret do webhook) e sempre reconsultando o recurso na API antes de confiar.
- Página do cliente: plano atual, próxima cobrança, faturas (QR Pix / link), trocar forma de pagamento, cancelar.
- Cobrança manual pelo ADM (marcar fatura como paga, dar dias extras).

---

## 6. Banco de dados

> Textos longos/credenciais em `TEXT` (sem VARCHAR gigante). Credenciais com cast `encrypted`.

### 6.1 Plataforma / SaaS

**users** — `id, name, email, password, phone, is_super_admin, last_login_at, timestamps`

**accounts** — `id, name, owner_user_id, document (cpf/cnpj) null, status (active/suspended/canceled), timezone, onboarding_step, settings (json), timestamps`

**account_user** — `account_id, user_id, role (owner/member)`

**plans** — `id, name, slug, price_monthly, price_yearly null, limits (json), features (json), is_public, is_active, sort, timestamps`

**subscriptions** — `id, account_id, plan_id, status (trial/active/past_due/suspended/canceled), is_lifetime, trial_ends_at, current_period_end, ends_at null, gateway, gateway_subscription_id, coupon_id null, timestamps`

**invoices** — `id, account_id, subscription_id, amount, status (pending/paid/overdue/refunded/canceled), due_date, paid_at, gateway_invoice_id, payment_url (text), method, timestamps`

**coupons** — `id, code unique, type (percent/fixed), value, duration_months null, max_uses null, used, expires_at null, active`

**usage_counters** — `id, account_id, metric (sends/day, links/day...), period (date), value` — unique `(account_id, metric, period)`

**admin_audit_logs** — `id, admin_user_id, account_id null, action, payload (json), ip, created_at`

**announcements** — `id, title, body (text), level, starts_at, ends_at` (avisos no painel do cliente)

### 6.2 Catálogo global (compartilhado)

**stores** — `id, key (shopee/ml), name, active, platform_credentials (text, encrypted)` — credenciais **da plataforma** usadas só para COLETA (sua conta Shopee API para buscar ofertas; token ML Developers).

**products** — `id, store_id, external_id, title (text), url (text), image_url (text), category, rating, sales_count, current_price, original_price, commission_rate, last_seen_at` — unique `(store_id, external_id)`

**price_history** — `id, product_id, price, original_price, captured_at` — índice `(product_id, captured_at)`

**catalog_offers** — `id, product_id, price, reference_price, discount_pct, score, source, expires_at, detected_at, status (live/expired)` — a "oferta do momento", igual para todos.

### 6.3 Dados do cliente (com `account_id`)

**store_connections** — `id, account_id, store_id, credentials (text, encrypted), status (ok/expired/error/pending), checked_at, last_error (text)`
- Shopee: `app_id`, `secret` **do cliente** (link sai com a comissão dele).
- ML: cookies do painel de afiliados **do cliente**.

**whatsapp_instances** — `id, account_id, name, external_instance_id, phone, status (connected/disconnected/qr_pending/banned), last_seen_at, daily_limit null`

**groups** — `id, account_id, whatsapp_instance_id, name, external_group_id, active, window_start, window_end, min_interval_minutes, max_per_day, auto_approve, stores (json), categories (json), min_discount, min_rating, min_sales, blacklist (json), template_id null`

**account_offers** — oferta do catálogo "aceita" pelo cliente
`id, account_id, catalog_offer_id null, product_id, status (pending/approved/queued/sent/rejected/expired/failed), caption (text) null, affiliate_url (text) null, score, origin (catalog/manual/watchlist), timestamps`
- `origin=manual`: cliente colou um link de produto no painel → sistema gera o link afiliado dele e envia.

**affiliate_links** — cache `id, account_id, product_id, url (text), sub_id, generated_at` — unique `(account_id, product_id)`

**dispatches** — `id, account_id, account_offer_id, group_id, status, provider_message_id, error (text), sent_at` — unique `(account_offer_id, group_id)`

**watchlist** — `id, account_id, product_id, target_price null, active`

**message_templates** — `id, account_id null (null = template padrão da plataforma), name, body (text), active`

**account_logs** — `id, account_id, level, context, message (text), created_at` (erros visíveis ao cliente: "cookie ML expirou", "WhatsApp desconectado")

---

## 7. Estrutura do código (app/)

```
app/
├── Contracts/
│   ├── StoreProvider.php        # collect(), affiliateLink(conn, url), refresh()
│   ├── WhatsappGateway.php      # instâncias + envio (multi-cliente)
│   └── BillingGateway.php       # assinatura/cobrança
├── Tenancy/
│   ├── BelongsToAccount.php     # trait + global scope
│   ├── CurrentAccount.php
│   └── Middleware/ResolveAccount.php
├── Billing/
│   ├── MercadoPagoGateway.php
│   ├── PlanLimits.php           # can('groups'), remaining('sends')...
│   └── SubscriptionService.php  # trial, suspender, reativar, vitalício
├── Stores/
│   ├── Shopee/ (ShopeeClient, ShopeeProvider)
│   └── MercadoLivre/ (MlSession, MlLinkGenerator, MlOfferScraper, MlItemApi, MercadoLivreProvider)
├── Whatsapp/HttpWhatsappGateway.php
├── Services/
│   ├── Catalog/CatalogCollector.php   # coleta global
│   ├── Catalog/OfferScorer.php        # desconto real, score
│   ├── Distribution/OfferMatcher.php  # catálogo → account_offers por filtros do grupo
│   ├── AffiliateLinkService.php       # link por cliente (cache)
│   ├── MessageFormatter.php
│   └── Distribution/DispatchScheduler.php
├── Jobs/ (CollectCatalog, MatchOffersForAccount, GenerateAffiliateLink, SendOfferToGroup, CheckStoreConnection, CheckWhatsappInstance)
├── Http/Controllers/
│   ├── Admin/  (Dashboard, Accounts, Plans, Subscriptions, Invoices, Coupons, Health, Logs, Impersonate, Announcements)
│   ├── App/    (Dashboard, Onboarding, Stores, Whatsapp, Groups, Offers, Watchlist, Templates, Reports, Billing)
│   ├── Public/ (Landing, Pricing, Register)
│   └── Webhooks/ (MercadoPagoWebhook, WhatsappWebhook)
└── Models/
```

---

## 8. Fluxo detalhado

### 8.1 Coleta global (plataforma)
1. `catalog:collect shopee|ml` a cada 30 min.
2. Normaliza → `products` + `price_history`.
3. `OfferScorer`: desconto real (vs. média 30 dias), nota, vendas, comissão → `catalog_offers` com score.

### 8.2 Distribuição por cliente
1. Nova `catalog_offer` → `OfferMatcher` verifica para cada conta **ativa** quais grupos aceitam (loja, categoria, desconto mínimo, nota, blacklist, dedup 7 dias).
2. Cria `account_offers` → `approved` se o grupo tem `auto_approve` (e o plano permite), senão `pending`.
3. Só contas com a loja conectada e status `ok` recebem ofertas daquela loja.

### 8.3 Link de afiliado (por cliente)
- Na hora de enfileirar o envio: `AffiliateLinkService` usa a `store_connection` **do cliente**.
  - Shopee: `generateShortLink` com o App ID/Secret do cliente + `subIds=[grupo_{id}]`.
  - ML: `MlLinkGenerator` com os cookies do cliente → `meli.la`.
- Cache em `affiliate_links` (mesmo produto não regenera).
- Falhou por sessão → `store_connection.status=expired`, avisa o cliente (painel + WhatsApp), pausa só aquela loja.

### 8.4 Envio
- `offers:dispatch` a cada minuto → por grupo: janela de horário, intervalo mínimo, `max_per_day`, limite diário do plano (`usage_counters`), instância conectada.
- Revalida o preço (`refresh`) antes de mandar; subiu/esgotou → `expired`.
- Jitter ±2 min. Fila Redis separada `whatsapp` com throttle por instância (nunca 2 envios simultâneos no mesmo número).

### 8.5 Contrato do WhatsApp (sua API)

```php
interface WhatsappGateway {
    public function createInstance(Account $a, string $name): InstanceRef;
    public function getQrCode(string $instanceId): ?string;        // base64/URL
    public function status(string $instanceId): InstanceStatus;
    public function listGroups(string $instanceId): array;          // para o cliente escolher
    public function sendImage(string $instanceId, string $chatId, string $imageUrl, string $caption): SendResult;
    public function sendText(string $instanceId, string $chatId, string $text): SendResult;
    public function deleteInstance(string $instanceId): void;
}
```

> Sua API precisa suportar **múltiplas instâncias** (um número por cliente) e **listar grupos**. Se ela não lista grupos, o cliente cola o ID manualmente.

---

## 9. Onboarding do cliente (assistente em passos)

1. **Cadastro** (nome, e-mail, celular) → trial 7 dias.
2. **Conectar WhatsApp** → QR code na tela → status "conectado".
3. **Escolher grupos** (lista vinda da API) → configurar horário e intervalo.
4. **Conectar Shopee** → tutorial com prints: onde pegar App ID/Secret → botão "Testar" gera um link real.
5. **Conectar Mercado Livre** → tutorial para copiar os cookies (fase futura: extensão Chrome faz sozinha) → "Testar" gera um `meli.la`.
6. **Filtros** (categorias, desconto mínimo) e **template**.
7. **Primeiro envio de teste** no grupo.

`accounts.onboarding_step` guarda onde parou; dashboard mostra checklist até completar.

---

## 10. Painel do cliente (`/app`)

- **Dashboard:** envios hoje/mês, ofertas pendentes, status das conexões (Shopee/ML/WhatsApp), uso do plano (barra de limites).
- **Ofertas:** pendentes/enviadas, aprovar/rejeitar em lote, editar legenda, "enviar agora", **"criar oferta a partir de link"** (manual).
- **Grupos:** configurações por grupo.
- **Conexões:** lojas e números WhatsApp, testar, reconectar.
- **Watchlist**, **Templates** (com preview).
- **Relatórios:** envios por grupo; conversões Shopee por subId (`conversionReport`); ML: import CSV do painel.
- **Assinatura:** plano, faturas, upgrade, cancelar.
- **Logs:** erros da conta em linguagem clara.

## 11. Painel ADM (`/admin`)

- **Dashboard:** MRR, clientes ativos/trial/inadimplentes, churn do mês, novos cadastros, envios totais, coletas OK/falhando.
- **Clientes:** lista + filtros, detalhes (uso, conexões, faturas, logs), **impersonar**, suspender/reativar, **dar plano vitalício/cortesia**, dar dias extras, trocar plano sem cobrança.
- **Planos:** CRUD + limites (JSON editável em formulário), público/privado (privado = vitalício interno, parcerias).
- **Assinaturas e faturas:** status, marcar pago manualmente, reenviar cobrança.
- **Cupons.**
- **Saúde:** última coleta Shopee/ML, taxa de erro dos geradores de link (se o ML mudou o endpoint, você vê aqui primeiro), filas (Horizon), instâncias WhatsApp caídas.
- **Avisos globais** (banner no painel dos clientes).
- **Logs de auditoria.**
- **Configurações da plataforma:** credenciais de coleta, Mercado Pago, API WhatsApp, termos de uso.

---

## 12. Sua conta (dono como cliente)

Seed inicial cria:
1. `users` você com `is_super_admin = true`.
2. `accounts` "Minha conta" com você como owner.
3. `plans` **"Vitalício"** (`is_public=false`, limites `null` = ilimitado).
4. `subscriptions` `is_lifetime=true`, `status=active`, `ends_at=null`.

Resultado: você usa o `/app` como qualquer cliente (seus grupos, seus links) e acessa o `/admin` pelo menu.

---

## 13. Agendamento

| Tarefa | Frequência |
|---|---|
| `catalog:collect shopee` | 30 min |
| `catalog:collect ml` | 30 min (defasado 15) |
| `offers:match` (catálogo → contas) | a cada coleta (job encadeado) |
| `offers:dispatch` | 1 min |
| `watchlist:check` | 1 h |
| `connections:check` (cookies ML, Shopee, WhatsApp) | 6 h |
| `offers:expire` | 15 min |
| `subscriptions:sweep` (trial vencido, carência, suspensão) | 1 h |
| `reports:shopee-conversions` | diário |
| limpeza `price_history` > 180 d, `dispatches` > 1 ano | diário |

---

## 14. Fases

### Fase 0 — Provas de conceito (1 dia) ⚠️ decide se o projeto segue
- [ ] ML: gerar `meli.la` por código com cookies; confirmar clique no painel ML.
- [ ] Shopee: assinatura + `productOfferV2` + `generateShortLink`.
- [ ] WhatsApp: criar instância, QR, listar grupos, enviar imagem+legenda pela sua API.

### Fase 1 — Núcleo multi-cliente, sem cobrança (4–5 dias)
- [ ] Projeto, auth, `accounts`, tenancy (trait + scope + testes de isolamento).
- [ ] Seed: super admin + conta vitalícia.
- [ ] Catálogo global (coleta Shopee/ML, histórico, score).
- [ ] Conexões por cliente (Shopee, ML, WhatsApp) + teste.
- [ ] Grupos, matcher, links por cliente, dispatcher.
- [ ] Painel `/app` básico (conexões, grupos, ofertas).
- ✅ **Marco:** você usando no seu grupo real.

### Fase 2 — SaaS vendável (4–5 dias)
- [ ] Planos + `PlanLimits` aplicado em todos os pontos (criar grupo, enviar, conectar loja).
- [ ] Assinatura + Mercado Pago (cartão recorrente + Pix mensal, webhook, faturas, trial, carência, suspensão).
- [ ] Onboarding em passos com tutoriais.
- [ ] Painel `/admin` (clientes, planos, faturas, impersonar, vitalício, saúde).
- [ ] Landing + página de preços + cadastro.
- [ ] Termos de uso e política de privacidade.
- ✅ **Marco:** primeiro cliente pagante.

### Fase 3 — Crescimento
- [ ] Extensão Chrome para conectar ML com 1 clique (maior atrito do onboarding).
- [ ] Relatórios de conversão, ranking de produtos que mais vendem.
- [ ] Aprovação de ofertas pelo WhatsApp privado.
- [ ] Membros por conta, programa de indicação.
- [ ] Novas lojas (Amazon, AliExpress, Magalu) via `StoreProvider` → upsell de plano.
- [ ] Telegram como segundo canal.

### Deploy
- VPS (2 vCPU / 4 GB para começar), Nginx + PHP-FPM, MySQL, Redis, Supervisor (Horizon), cron, backup diário, SSL.

---

## 15. Riscos (visão SaaS)

| Risco | Impacto | Mitigação |
|---|---|---|
| ML muda o gerador interno | **alto** — todos os clientes ML param juntos | código isolado em `MlLinkGenerator`; alerta de taxa de erro no ADM; plano B Playwright; comunicar via aviso global; vender Shopee como "base" e ML como recurso |
| Cookie ML expira por cliente | médio — atrito | checagem 6 h, aviso claro, extensão Chrome (fase 3) |
| Termos do ML/Shopee sobre automação | médio | cada cliente usa **a própria conta**; termos de uso do SaaS deixam isso explícito |
| Ban de número WhatsApp do cliente | médio | limites, jitter, janela de horário, orientações no onboarding, responsabilidade do cliente nos termos |
| Bloqueio da coleta (scraping ML) | médio | coleta global única (poucas requisições), intervalo, cache |
| Vazamento entre clientes | **alto** | global scope + testes de isolamento + credenciais criptografadas |
| Inadimplência | baixo | carência curta + suspensão automática |
| LGPD (dados dos clientes, cookies) | médio | criptografia, exclusão de dados ao cancelar, política de privacidade |
| CONAR (identificação de publicidade) | baixo | decisão do dono: modelos sem #publi; termos deixam a responsabilidade com o cliente |

---

## 16. Pré-requisitos

**Seus (plataforma):**
- [ ] Conta Shopee Afiliados + App ID/Secret (coleta global e sua conta).
- [ ] Conta Afiliados ML.
- [ ] App ML Developers (token API de itens).
- [ ] Doc da sua API de WhatsApp (multi-instância, QR, listar grupos, envio).
- [ ] Conta Mercado Pago com credenciais de produção e de teste (Access Token + secret do webhook).
- [ ] Nome/domínio do produto.

**De cada cliente:** conta aprovada nos programas de afiliado + App ID/Secret Shopee + cookies ML + número WhatsApp.

---

## 17. Status da implementação (2026-11-23)

Projeto criado em `C:\laragon\www\ofertas` (Laravel 12, MySQL `ofertas`). Fases 1 e 2 codificadas + observabilidade; **51 testes automatizados passando** (APIs externas simuladas).

### Rodar localmente
```
php artisan migrate --seed          # cria lojas, planos, template padrão, seu ADM + conta vitalícia
php artisan serve                   # ou http://ofertas.test após recarregar o Laragon
php artisan queue:work
php artisan schedule:work           # agendador (coleta, envio, cobrança...)
```
Login ADM: `ADMIN_EMAIL` / `ADMIN_PASSWORD` do `.env` (senha gerada pelo seeder).

### Falta para ir ao ar (depende de credenciais reais)
- [ ] ADM → Configurações: Shopee App ID/Secret (coleta), Mercado Pago (token + secret do webhook), seu celular para alertas, contato de suporte.
- [ ] ADM → API do WhatsApp: URL, token, rotas e campos da sua API (tudo pelo painel, com botões de teste).
- [ ] ADM → Saúde: colar cookies de uma conta ML logada (o ML bloqueia acesso anônimo com "tráfego suspeito" — verificado).
- [ ] Validar com conta real: seletores das páginas de ofertas do ML e o gerador `meli.la` (testados só com HTML/respostas simuladas).
- [ ] Validar o `conversionReport` da Shopee (importação de vendas) com conta real.
- [ ] Recuperação de senha por e-mail (não implementada).

### Observabilidade (2026-11-24)
- `integration_logs`: toda chamada a WhatsApp, Shopee, ML e Mercado Pago (e webhooks recebidos), com tempo, HTTP, erro e segredos mascarados. Sucesso 30 dias, erro 90 dias.
- `offer_events`: linha do tempo de cada oferta (criada → aprovada → fila → preço conferido → link → enviada/falhou).
- `account_logs` (contexto "atividade"): quem fez o quê no painel do cliente; ações do ADM dentro da conta marcadas com [ADM].
- `collect_runs`: histórico de cada coleta (lidos, ofertas novas, distribuídas, duração, erro).
- `tracked_links` + `link_clicks`: link `/r/{código}` opcional por grupo; ignora robôs (prévia do WhatsApp) e repetição em 24h.
- `conversions`: vendas/comissões da Shopee importadas a cada 3h; o subId `g{grupo}` diz qual grupo vendeu.
- `platform:alerts` a cada 15 min: coleta parada/falhando, falhas de WhatsApp, gerador do ML quebrado em várias contas, fila travada, erros do Mercado Pago → painel + WhatsApp do ADM.
- Telas: cliente → Histórico (envios, integrações, atividade, avisos), detalhe da oferta, Relatórios com gráficos e CSV; ADM → Relatórios, Logs de integração, Sistema (agendador, fila, tarefas com falha, log de erros), API do WhatsApp.

### Antiban (2026-11-24)
Todo disparo passa pelo `AntibanPolicy` (regras por NÚMERO, somando todos os grupos), configurável em **ADM → API do WhatsApp → Antiban**, com perfis Conservador / Equilibrado / Agressivo:
- horário de silêncio da plataforma; espaçamento sorteado entre mensagens do mesmo número; intervalo mínimo por grupo;
- mesmo produto espaçado entre grupos do mesmo número; limites por hora e por dia;
- pausa programada após N mensagens seguidas; aquecimento de número novo (limite diário sobe por N dias);
- "digitando…" proporcional ao texto (rota opcional da API); rodízio de modelos de mensagem;
- pausa automática após falhas seguidas ou HTTP 429, com aviso ao cliente e botão "retomar".
O cliente vê, por número: enviados hoje / limite, aquecimento, próximo envio e pausas.

### WhatsApp via wZax (2026-11-24)
Provedor padrão: **wZax** (`WzaxGateway`, docs em https://wzax.cloud/docs). O ADM só cola o token da conta wZax em ADM → API do WhatsApp; "API própria" continua disponível (`HttpWhatsappGateway`).
- Token da conta (Bearer) cria/remove instâncias; token da instância (na URL) faz status, QR, grupos e envio. `external_instance_id` = token da instância (mascarado nos logs).
- Imagem vai em base64 (`MediaFetcher` baixa a foto e converte webp/png para JPEG); sem imagem, envia só texto.
- HTTP 429 do antiban do wZax: respeita `retry_after`, devolve a oferta para a fila, sem pausar o número.
- Webhook `/webhooks/wzax/{segredo}`: conectado, desconectado, deslogado, QR, bloqueio temporário (pausa o número). Só é registrado quando o sistema tem URL pública HTTPS.
- O wZax não tem "digitando" no envio avulso: o antiban só espera o tempo equivalente.

### Revisão geral (2026-11-24)
- Segurança: nomes de grupo do WhatsApp montados com textContent (XSS); CSV neutraliza fórmulas (= + - @).
- Oferta com preço novo substitui a anterior ainda na fila do mesmo grupo (não sai 2x).
- Coleta pulada (sem credencial / ML bloqueado) não conta como erro nem gera alerta; ML com `ml_auto_collect` desligado por padrão (toggle em ADM → Saúde); `catalog:collect --force` ignora.
- ML: conferência de preço não lê a página bloqueada.
- wZax: `whatsapp:sync-webhooks` e sincronização ao salvar o wZax, para números antigos.
- Recuperação de senha por e-mail; SMTP configurável em ADM → Configurações.

### Modelos de mensagem (2026-11-24)
7 modelos da plataforma (`MessageTemplateSeeder`): Padrão, Achadinho do dia, Direto ao ponto, Conversa, Economia em destaque, Vitrine, Em alta. Rodízio automático (antiban) alterna entre eles + os do cliente, sem repetir o mesmo modelo em seguida no grupo. Novas variáveis: `{economia}`, `{economia_linha}`, `{na_loja}`. Tela de Mensagens mostra prévia renderizada.

### Nichos e filtros de grupo (2026-11-24)
`App\Support\Niches`: 16 nichos com palavras de inclusão/exclusão; produto classificado pelo título ao entrar no catálogo (`products.niches`, aceita plural). Grupo: nichos marcados OU palavras; preço mínimo; comissão mínima (só Shopee informa). `php artisan catalog:classify` reclassifica após mudar as listas.

### Vários números por grupo (2026-11-24)
Tabela `group_senders` (grupo × número, prioridade, verificação de participação). `SenderPicker` escolhe, antes de cada oferta, um número que pode enviar agora (conectado, sem pausa, fora do intervalo, dentro dos limites, sem repetir produto). Estratégias: rodízio (mais tempo sem enviar) ou prioridade. O número escolhido fica em `account_offers.whatsapp_instance_id`; se o envio falha, tenta o próximo número. Tela do grupo: marcar números, ordem, estratégia, "Verificar participação"; teste de envio sai por todos.
