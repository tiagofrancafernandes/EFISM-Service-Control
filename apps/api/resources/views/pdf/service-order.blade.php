<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $order->code }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1f2937; }
        h1 { font-size: 18px; margin: 0 0 4px 0; }
        h2 { font-size: 13px; margin: 18px 0 6px 0; padding-bottom: 3px; border-bottom: 1px solid #d1d5db; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 3px 4px; vertical-align: top; text-align: left; }
        .label { width: 28%; color: #6b7280; }
        .muted { color: #6b7280; }
        .block { white-space: pre-wrap; }
        .photo { display: inline-block; margin: 0 6px 6px 0; }
        .photo img { max-width: 220px; max-height: 160px; border: 1px solid #d1d5db; }
        .signature img { max-width: 260px; max-height: 110px; }
    </style>
</head>
<body>
    <h1>{{ __('service_order_pdf.title') }}</h1>
    <p class="muted">
        {{ __('service_order_pdf.order') }}: <strong>{{ $order->code }}</strong>
        &middot; {{ __('service_order_pdf.protocol') }}: <strong>{{ $order->protocol }}</strong>
        @if ($ticket)
            &middot; {{ __('service_order_pdf.ticket') }}: {{ $ticket->code }}
        @endif
    </p>

    <h2>{{ __('service_order_pdf.customer') }}</h2>
    <table>
        <tr><td class="label">{{ __('service_order_pdf.name') }}</td><td>{{ $customer?->name }}</td></tr>
        @if ($customer?->document)
            <tr><td class="label">{{ __('service_order_pdf.document') }}</td><td>{{ $customer->document }}</td></tr>
        @endif
        @if ($customer?->phone)
            <tr><td class="label">{{ __('service_order_pdf.phone') }}</td><td>{{ $customer->phone }}</td></tr>
        @endif
        @if ($customer?->email)
            <tr><td class="label">{{ __('service_order_pdf.email') }}</td><td>{{ $customer->email }}</td></tr>
        @endif
        <tr><td class="label">{{ __('service_order_pdf.address') }}</td><td>{{ $order->address ?: $customerAddress }}</td></tr>
    </table>

    <h2>{{ __('service_order_pdf.service') }}</h2>
    <table>
        <tr><td class="label">{{ __('service_order_pdf.subject') }}</td><td>{{ $order->title }}</td></tr>
        <tr><td class="label">{{ __('service_order_pdf.description') }}</td><td class="block">{{ $order->description }}</td></tr>
        <tr><td class="label">{{ __('service_order_pdf.technician') }}</td><td>{{ $technician?->name ?? '-' }}</td></tr>
        <tr><td class="label">{{ __('service_order_pdf.scheduled_for') }}</td><td>{{ $dates['scheduled_for'] }}</td></tr>
        <tr><td class="label">{{ __('service_order_pdf.started_at') }}</td><td>{{ $dates['started_at'] }}</td></tr>
        <tr><td class="label">{{ __('service_order_pdf.completed_at') }}</td><td>{{ $dates['completed_at'] }}</td></tr>
    </table>

    <h2>{{ __('service_order_pdf.checklist') }}</h2>
    @if (count($checklist) === 0)
        <p class="muted">{{ __('service_order_pdf.none') }}</p>
    @else
        <table>
            @foreach ($checklist as $item)
                <tr>
                    <td style="width: 70px;">{{ ($item['checked'] ?? false) ? '[x] ' . __('service_order_pdf.checked') : '[ ] ' . __('service_order_pdf.unchecked') }}</td>
                    <td>
                        {{ $item['label'] }}
                        @if ($item['required'] ?? false)
                            <span class="muted">({{ __('service_order_pdf.required') }})</span>
                        @endif
                        @if (!empty($item['note']))
                            <br><span class="muted">{{ $item['note'] }}</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </table>
    @endif

    <h2>{{ __('service_order_pdf.technical_report') }}</h2>
    <p class="block">{{ $order->technical_report }}</p>

    <h2>{{ __('service_order_pdf.photos_before') }}</h2>
    @forelse ($beforePhotos as $photo)
        <div class="photo"><img src="{{ $photo['uri'] }}" alt="{{ $photo['name'] }}"></div>
    @empty
        <p class="muted">{{ __('service_order_pdf.none') }}</p>
    @endforelse

    <h2>{{ __('service_order_pdf.photos_after') }}</h2>
    @forelse ($afterPhotos as $photo)
        <div class="photo"><img src="{{ $photo['uri'] }}" alt="{{ $photo['name'] }}"></div>
    @empty
        <p class="muted">{{ __('service_order_pdf.none') }}</p>
    @endforelse

    <h2>{{ __('service_order_pdf.signature') }}</h2>
    <div class="signature">
        @if ($signature)
            <img src="{{ $signature }}" alt="{{ __('service_order_pdf.signature') }}">
        @endif
    </div>
    <p>
        {{ __('service_order_pdf.signed_by') }}: <strong>{{ $order->client_signer_name }}</strong>
        &middot; {{ __('service_order_pdf.signed_at') }}: {{ $dates['signed_at'] }}
    </p>
</body>
</html>
