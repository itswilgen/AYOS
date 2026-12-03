{{-- Plain text, so nothing here is HTML-escaped. --}}
{!! $headline !!}

{!! $greeting !!}

@foreach ($introLines as $introLine)
{!! $introLine !!}

@endforeach
@foreach ($details as $label => $value)
{!! $label !!}: {!! $value !!}
@endforeach

@isset($actionText)
{!! $actionText !!}: {!! $actionUrl !!}

@endisset
@foreach ($outroLines as $outroLine)
{!! $outroLine !!}

@endforeach
--
AYOS. Kailangan mo? I-AYOS natin.
Questions? Reply to this email or write to {!! $supportEmail !!}.
You get this email because you have an AYOS account.
Privacy: {!! $siteUrl !!}/privacy
Terms: {!! $siteUrl !!}/terms
