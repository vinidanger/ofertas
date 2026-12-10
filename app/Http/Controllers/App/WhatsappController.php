<?php

namespace App\Http\Controllers\App;

use App\Contracts\WhatsappGateway;
use App\Models\Group;
use App\Models\WhatsappInstance;
use App\Services\HealthChecker;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Services\Logging\Activity;

class WhatsappController extends AppController
{
    public function __construct(protected WhatsappGateway $whatsapp)
    {
    }

    public function index()
    {
        $antiban = app(\App\Whatsapp\AntibanPolicy::class);
        $instances = WhatsappInstance::withCount('senderGroups')->get();
        return view('app.whatsapp', [
            'instances' => $instances,
            'summaries' => $instances->mapWithKeys(fn ($i) => [$i->id => $antiban->summary($i)]),
        ]);
    }

    public function store(Request $request)
    {
        $this->ensureOwner();
        $this->limits()->assertCanAdd($this->account(), 'whatsapp_instances');
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);

        $externalName = 'ofertas-' . $this->account()->id . '-' . Str::lower(Str::random(6));
        $externalId = $this->whatsapp->createInstance($externalName);

        $instance = WhatsappInstance::create([
            'name' => $data['name'],
            'external_instance_id' => $externalId,
            'status' => 'qr_pending',
        ]);
        Activity::log("Criou o número de WhatsApp \"{$instance->name}\".");
        return redirect()->route('app.whatsapp.index', ['qr' => $instance->id])->with('success', 'Número criado. Leia o QR Code com o WhatsApp do celular.');
    }

    /** JSON: QR atual + status (a tela consulta a cada 5s). */
    public function qr(WhatsappInstance $instance, HealthChecker $health)
    {
        $instance = $health->refreshInstance($instance);
        $qr = null;
        if ($instance->status !== 'connected') {
            try {
                $qr = $this->whatsapp->getQrCode($instance->external_instance_id);
            } catch (\Throwable $e) {
                return response()->json(['status' => $instance->status, 'qr' => null, 'error' => $e->getMessage()]);
            }
        }
        return response()->json(['status' => $instance->status, 'label' => $instance->statusLabel(), 'phone' => $instance->phone, 'qr' => $qr]);
    }

    public function status(WhatsappInstance $instance, HealthChecker $health)
    {
        $instance = $health->refreshInstance($instance);
        return back()->with('success', "Status: {$instance->statusLabel()}");
    }

    /** JSON: grupos do número, para escolher no cadastro de grupo. */
    public function groups(WhatsappInstance $instance)
    {
        try {
            $groups = $this->whatsapp->listGroups($instance->external_instance_id);
        } catch (\Throwable $e) {
            return response()->json(['groups' => [], 'error' => $e->getMessage()], 422);
        }
        $existing = Group::pluck('external_group_id')->all();
        return response()->json(['groups' => array_map(fn ($g) => $g + ['added' => in_array($g['id'], $existing, true)], $groups)]);
    }

    public function resume(WhatsappInstance $instance, \App\Whatsapp\AntibanPolicy $antiban)
    {
        $antiban->resume($instance);
        Activity::log("Retomou os envios do número \"{$instance->name}\" (pausa do antiban).");
        return back()->with('success', 'Envios retomados.');
    }

    public function destroy(WhatsappInstance $instance)
    {
        $this->ensureOwner();
        try {
            if ($instance->external_instance_id) {
                $this->whatsapp->deleteInstance($instance->external_instance_id);
            }
        } catch (\Throwable $e) {
            report($e);
        }
        $instance->delete();
        Activity::log("Removeu o número de WhatsApp \"{$instance->name}\".");
        return redirect()->route('app.whatsapp.index')->with('success', 'Número removido.');
    }
}
