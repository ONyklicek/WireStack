{{-- The page verify-record-preview loads into the preview frame: an
     application's frontend, reduced to the invoice number it was served with. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice {{ $invoice->number }}</title>
</head>
<body style="font-family: system-ui, sans-serif; margin: 0; padding: 2rem; background: #fff; color: #111;">
    <p style="margin: 0; font-size: .75rem; letter-spacing: .08em; text-transform: uppercase; color: #6b7280;">Invoice</p>
    <h1 style="margin: .25rem 0 1rem; font-size: 2rem;" data-testid="frame-number">{{ $invoice->number }}</h1>
    <p style="margin: 0; color: #374151;">{{ $invoice->customer }}</p>
</body>
</html>
