<?php

namespace App\Contracts;

/**
 * Contrato da API de WhatsApp (multi-instância: um número por cliente).
 */
interface WhatsappGateway
{
    /** Cria instância e devolve o ID externo. */
    public function createInstance(string $name): string;

    /** QR Code (data URI base64 ou URL) ou null se já conectado. */
    public function getQrCode(string $instanceId): ?string;

    /** @return array{connected: bool, status: string, phone: ?string} */
    public function status(string $instanceId): array;

    /** @return array<int, array{id: string, name: string}> */
    public function listGroups(string $instanceId): array;

    /** Envia imagem com legenda. Devolve ID da mensagem (ou ''). */
    public function sendImage(string $instanceId, string $chatId, string $imageUrl, string $caption): string;

    public function sendText(string $instanceId, string $chatId, string $text): string;

    public function deleteInstance(string $instanceId): void;

    /** "Digitando…" no chat (opcional: não faz nada se a API não tiver a rota). */
    public function sendTyping(string $instanceId, string $chatId, int $milliseconds): void;
}
