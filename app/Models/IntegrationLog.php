<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntegrationLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['account_id', 'service', 'action', 'direction', 'status', 'http_status', 'duration_ms', 'endpoint', 'request', 'response', 'error', 'context', 'created_at'];

    protected function casts(): array
    {
        return ['context' => 'array', 'created_at' => 'datetime'];
    }

    public const SERVICES = [
        'whatsapp' => 'WhatsApp',
        'shopee' => 'Shopee',
        'ml' => 'Mercado Livre',
        'mercadopago' => 'Mercado Pago',
    ];

    public const ACTIONS = [
        'send_image' => 'Envio de imagem',
        'send_text' => 'Envio de texto',
        'create_instance' => 'Criar número',
        'qr_code' => 'QR Code',
        'status' => 'Status do número',
        'groups' => 'Listar grupos',
        'delete_instance' => 'Remover número',
        'generate_link' => 'Gerar link de afiliado',
        'product_offers' => 'Buscar ofertas',
        'conversion_report' => 'Relatório de vendas',
        'page' => 'Ler página',
        'webhook' => 'Webhook recebido',
        'preapproval' => 'Assinatura (cartão)',
        'payment' => 'Pagamento',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function serviceLabel(): string
    {
        return self::SERVICES[$this->service] ?? $this->service;
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? $this->action;
    }
}
