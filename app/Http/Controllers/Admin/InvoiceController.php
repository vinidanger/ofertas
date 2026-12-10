<?php

namespace App\Http\Controllers\Admin;

use App\Billing\SubscriptionService;
use App\Http\Controllers\Controller;
use App\Models\AdminAuditLog;
use App\Models\Invoice;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $invoices = Invoice::with('account')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()->paginate(40)->withQueryString();
        return view('admin.invoices', ['invoices' => $invoices, 'status' => $request->query('status')]);
    }

    public function markPaid(Invoice $invoice, SubscriptionService $subs)
    {
        $subs->markInvoicePaid($invoice, 'manual');
        AdminAuditLog::record('invoice.paid', $invoice->account_id, ['invoice' => $invoice->id]);
        return back()->with('success', 'Fatura marcada como paga e período liberado.');
    }

    public function cancel(Invoice $invoice)
    {
        $invoice->update(['status' => 'canceled']);
        AdminAuditLog::record('invoice.cancel', $invoice->account_id, ['invoice' => $invoice->id]);
        return back()->with('success', 'Fatura cancelada.');
    }
}
