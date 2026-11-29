{{-- PDF invoice (T2-06). CSS sengaja sederhana: dompdf tidak mendukung flexbox, variabel CSS, maupun media query. --}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ __('projects.invoice.document_title', ['number' => $invoice->invoice_number], 'id') }} / {{ __('projects.invoice.document_title', ['number' => $invoice->invoice_number], 'en') }}</title>
    <style>
        @page { size: A4; margin: 18mm; }
        body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #14251f; }
        h1 { margin: 12px 0 0; font-size: 26px; letter-spacing: 1px; }
        p { margin: 4px 0; color: #53635c; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { padding: 9px 8px; border-bottom: 1px solid #dce4df; text-align: left; vertical-align: top; }
        th { color: #53635c; font-size: 9px; text-transform: uppercase; letter-spacing: 1px; }
        table.head { margin-top: 0; border-bottom: 2px solid #145c49; }
        table.head td { border-bottom: 0; padding: 0 0 18px; }
        .head-main { width: 60%; }
        .meta { text-align: right; }
        .client { margin: 26px 0 0; }
        .numeric { text-align: right; }
        .summary { width: 50%; margin-left: 50%; }
        .summary td { padding: 5px 8px; border-bottom: 0; }
        .summary tr.grand td { border-top: 2px solid #145c49; font-size: 14px; font-weight: bold; padding-top: 9px; }
        .status { display: inline-block; margin-top: 16px; border: 1px solid #dce4df; border-radius: 10px; padding: 4px 9px; font-size: 10px; }
        footer { margin-top: 36px; border-top: 1px solid #dce4df; padding-top: 12px; font-size: 10px; }
    </style>
</head>
<body>
    @include('invoices.partials.document')
</body>
</html>
