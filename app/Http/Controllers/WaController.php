<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\WaClickLog;
use App\Services\Audit;
use App\Support\NomorWa;
use App\Support\TemplatePesan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** FR-29 dan BR-09: tombol Ingatkan via WA membuka wa.me dengan pesan siap kirim dan mencatat waktu klik. */
class WaController extends Controller
{
    public function buka(Request $request, Bill $bill): RedirectResponse
    {
        Gate::authorize('ingatkanWa', $bill);
        $bill->loadMissing('lease.penanggungJawab', 'lease.unit.property');
        $nomor = $bill->lease->penanggungJawab?->no_hp;

        if (! NomorWa::valid($nomor)) {
            return back()->with('galat', 'Nomor WhatsApp penanggung jawab belum valid. Perbarui data penghuni.');
        }

        WaClickLog::query()->create(['bill_id' => $bill->id, 'user_id' => $request->user()->id]);
        Audit::catat('tagihan', 'Ingatkan via WA', $bill, ['kode' => $bill->kode], $request->user());

        return redirect()->away(NomorWa::tautan($nomor, TemplatePesan::pesanWa($bill)));
    }
}
