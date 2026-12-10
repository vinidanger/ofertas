<?php

namespace App\Http\Controllers\Webhooks;

use App\Contracts\BillingGateway;
use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MercadoPagoWebhookController extends Controller
{
    public function __invoke(Request $request, BillingGateway $gateway)
    {
        try {
            $gateway->handleWebhook($request);
        } catch (IntegrationException $e) {
            Log::warning('Webhook Mercado Pago: ' . $e->getMessage(), ['payload' => $request->all()]);
            return response()->json(['ok' => false], str_contains($e->getMessage(), 'Assinatura') ? 401 : 200);
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['ok' => false], 500); // MP tenta de novo
        }
        return response()->json(['ok' => true]);
    }
}
