<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Support\InvoiceDocument;
use Illuminate\View\View;

class InvoicePrintController extends Controller
{
    public function __invoke(string $invoice): View
    {
        $record = Invoice::query()
            ->visibleTo(auth()->user())
            ->with(['project.client:id,name,email', 'items'])
            ->findOrFail($invoice);

        $this->authorize('download', $record);

        $backUrl = auth()->user()->isAdmin()
            ? route('admin.projects.negotiation', $record->project_id)
            : route('portal.projects.negotiation', $record->project_id);

        $document = InvoiceDocument::data();

        return view('invoices.print', [
            'invoice' => $record,
            'backUrl' => $backUrl,
            'company' => $document['company'],
            'bank' => $document['bank'],
            'footers' => $document['footers'],
        ]);
    }
}
