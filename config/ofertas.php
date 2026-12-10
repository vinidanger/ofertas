<?php

/*
 * Configurações padrão da plataforma. Valores salvos no ADM (platform_settings)
 * têm prioridade sobre estes — use App\Support\Settings::get().
 */
return [

    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrador'),
        'email' => env('ADMIN_EMAIL', 'admin@ofertas.test'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'shopee' => [
        'endpoint' => 'https://open-api.affiliate.shopee.com.br/graphql',
        // credenciais da PLATAFORMA (usadas só para coletar o catálogo)
        'app_id' => env('SHOPEE_APP_ID'),
        'secret' => env('SHOPEE_SECRET'),
        'collect_keywords' => '', // vazio = mais vendidos gerais; separe por vírgula
        'collect_pages' => 3,
    ],

    'ml' => [
        'access_token' => env('ML_ACCESS_TOKEN'), // opcional (API de itens)
        'link_endpoint' => 'https://www.mercadolivre.com.br/affiliate-program/api/v2/affiliates/linkbuilder/createLink',
        'offer_pages' => [
            'ml_ofertas_dia' => 'https://www.mercadolivre.com.br/ofertas',
            'ml_relampago' => 'https://www.mercadolivre.com.br/ofertas?promotion_type=lightning',
        ],
        'collect_pages' => 3,
        // o ML bloqueia leitura de páginas pelo servidor (reCAPTCHA); ligue só se tiver outra fonte
        'auto_collect' => false,
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36',
        'request_delay_ms' => 1500,
    ],

    'mercadopago' => [
        'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
        'base_url' => 'https://api.mercadopago.com',
    ],

    /*
     * API de WhatsApp: valores INICIAIS. O ADM configura tudo no painel
     * (ADM → API do WhatsApp); o que for salvo lá substitui isto.
     */
    'whatsapp' => [
        // 'wzax' (padrão, integração nativa) ou 'custom' (API própria configurada campo a campo)
        'driver' => 'wzax',
        'wzax' => [
            'base_url' => 'https://wzax.cloud',
            'webhook_enabled' => true,
        ],
        'base_url' => env('WHATSAPP_BASE_URL'),
        'token' => env('WHATSAPP_TOKEN'),
        'auth_header' => 'Authorization',
        'auth_prefix' => 'Bearer ',
        'auth_location' => 'header', // header|query
        'auth_query_param' => 'token',
        'timeout' => 30,
        'routes' => [
            'create_instance' => ['POST', '/instance/create'],
            'qr_code' => ['GET', '/instance/{instance}/qrcode'],
            'status' => ['GET', '/instance/{instance}/status'],
            'groups' => ['GET', '/instance/{instance}/groups'],
            'send_image' => ['POST', '/instance/{instance}/send-image'],
            'send_text' => ['POST', '/instance/{instance}/send-text'],
            'delete_instance' => ['DELETE', '/instance/{instance}'],
            // opcional: "digitando…" (deixe o caminho vazio se a sua API não tiver)
            'send_typing' => ['POST', ''],
        ],
        'fields' => [
            // corpo enviado
            'instance_name' => 'name',
            'chat_id' => 'chatId',
            'image_url' => 'image',
            'caption' => 'caption',
            'text' => 'text',
            'instance_body' => '',
            'typing_ms' => 'delay',
            // respostas (dot path)
            'res_instance_id' => 'instance.id',
            'res_qr' => 'qrcode',
            'res_status' => 'status',
            'res_phone' => 'phone',
            'res_groups' => 'groups',
            'res_group_id' => 'id',
            'res_group_name' => 'name',
            'res_message_id' => 'messageId',
        ],
        // valores de status da sua API que significam "conectado"
        'connected_values' => ['connected', 'open', 'CONNECTED', 'online'],
        // instância da PLATAFORMA usada para avisar clientes (cobrança, cookie expirado...)
        'notify_instance' => '',
        // como montar o chatId de um celular na sua API ({phone} = 55DDDNUMERO)
        'notify_chat_format' => '{phone}',

        /*
         * Antiban: ritmo humano por NÚMERO (vale para todos os grupos daquele número).
         * O ADM ajusta tudo em ADM → API do WhatsApp → Antiban.
         */
        'antiban' => [
            'enabled' => true,
            // horário de silêncio da plataforma (nenhum número envia)
            'quiet_start' => '22:30',
            'quiet_end' => '07:30',
            // espera entre QUAISQUER duas mensagens do mesmo número (segundos, sorteado no intervalo)
            'gap_min_seconds' => 45,
            'gap_max_seconds' => 150,
            // menor intervalo que um grupo pode configurar (minutos)
            'group_interval_floor' => 5,
            // variação sorteada somada ao intervalo do grupo (% a mais), para nunca repetir a mesma minutagem
            'group_interval_jitter_pct' => 60,
            // o mesmo produto não vai para outro grupo do mesmo número antes de X minutos
            'same_product_gap_minutes' => 15,
            // limites por número
            'max_per_hour' => 30,
            'max_per_day' => 300,
            // pausa programada: depois de N mensagens seguidas, descansa um tempo sorteado
            'burst_size' => 12,
            'burst_pause_min_minutes' => 10,
            'burst_pause_max_minutes' => 25,
            // aquecimento de número novo: começa com X/dia e sobe até max_per_day em N dias
            'warmup_enabled' => true,
            'warmup_days' => 14,
            'warmup_start_per_day' => 20,
            // simula "digitando…" antes de enviar (precisa da rota send_typing; sem ela só espera)
            'typing_enabled' => true,
            'typing_chars_per_second' => 25,
            'typing_max_seconds' => 8,
            // alterna entre os modelos de mensagem da conta quando o grupo não fixou um
            'rotate_templates' => true,
            // proteção contra falhas: pausa o número depois de N erros seguidos
            'failure_pause_after' => 3,
            'failure_pause_minutes' => 30,
            // HTTP 429 (muitas requisições) na API: pausa o número
            'rate_limit_pause_minutes' => 60,
        ],
    ],

    'curation' => [
        'reference_days' => 30,
        'min_discount_catalog' => 10, // % mínimo para entrar no catálogo
        'history_keep_days' => 180,
    ],

    'dispatch' => [
        'jitter_seconds' => 120,
        'revalidate_price' => true,
        'price_tolerance_pct' => 3, // tolera subir até 3% antes de expirar
    ],

    'billing' => [
        'grace_days' => 3,
        'pix_days_before' => 3,
        'default_trial_days' => 7,
        'data_retention_days' => 30,
    ],
];
