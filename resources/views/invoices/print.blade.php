<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('projects.invoice.document_title', ['number' => $invoice->invoice_number], 'id') }} / {{ __('projects.invoice.document_title', ['number' => $invoice->invoice_number], 'en') }}</title>
    <style>
        :root { color-scheme: light; font-family: Arial, Helvetica, sans-serif; color: #14251f; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f4f7f5; }
        .toolbar { display: flex; justify-content: flex-end; gap: 12px; max-width: 860px; margin: 24px auto 12px; }
        .toolbar a, .toolbar button { border: 0; border-radius: 8px; padding: 10px 14px; background: #145c49; color: white; font: inherit; text-decoration: none; cursor: pointer; }
        .sheet { max-width: 860px; margin: 0 auto 40px; padding: 56px; background: white; box-shadow: 0 12px 40px #17382a14; }
        table.head { margin: 0; border-bottom: 2px solid #145c49; }
        table.head td { border-bottom: 0; padding: 0 0 24px; vertical-align: top; }
        h1 { margin: 0; font-size: 30px; letter-spacing: .04em; }
        p { margin: 6px 0; color: #53635c; }
        .meta { text-align: right; }
        .client { margin: 32px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        th, td { padding: 12px 10px; border-bottom: 1px solid #dce4df; text-align: left; }
        th { color: #53635c; font-size: 12px; text-transform: uppercase; letter-spacing: .06em; }
        .numeric { text-align: right; font-variant-numeric: tabular-nums; }
        .summary { margin: 20px 0 0 auto; width: 100%; max-width: 360px; border-collapse: collapse; }
        .summary td { padding: 6px 10px; border-bottom: 0; }
        .summary tr.grand td { border-top: 2px solid #145c49; font-size: 20px; font-weight: 700; padding-top: 12px; }
        .total { display: flex; justify-content: flex-end; margin-top: 20px; font-size: 20px; font-weight: 700; }
        .status { display: inline-block; margin-top: 18px; border: 1px solid #dce4df; border-radius: 999px; padding: 5px 10px; font-size: 13px; }
        footer { margin-top: 48px; border-top: 1px solid #dce4df; padding-top: 16px; font-size: 12px; }
        @media (max-width: 640px) { .sheet { margin: 0; padding: 24px; } }
        @media print { body { background: white; } .toolbar { display: none; } .sheet { max-width: none; margin: 0; padding: 0; box-shadow: none; } @page { size: A4; margin: 18mm; } }
    </style>
</head>
<body>
    <nav class="toolbar" aria-label="{{ __('projects.invoice.print_actions', [], 'id') }} / {{ __('projects.invoice.print_actions', [], 'en') }}">
        <a href="{{ $backUrl }}">{{ __('ui.back', [], 'id') }} / {{ __('ui.back', [], 'en') }}</a>
        <a href="{{ route('admin.invoices.pdf', $invoice->id) }}">{{ __('projects.invoice.download_pdf', [], 'id') }} / {{ __('projects.invoice.download_pdf', [], 'en') }}</a>
        <button type="button" onclick="window.print()">{{ __('projects.invoice.save_pdf', [], 'id') }} / {{ __('projects.invoice.save_pdf', [], 'en') }}</button>
    </nav>
    <main class="sheet">
        @include('invoices.partials.document')
    </main>
</body>
</html>
