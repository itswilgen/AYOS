{{-- The AYOS email. Email apps ignore stylesheets, so styles are inline; the colours are the tokens in src/styles/tokens.css. --}}
@php
    $sky = '#126c9e'; $orange = '#c84f19'; $ink = '#18232b'; $body = '#4f5b63'; $muted = '#5a666e'; $line = '#d6e4ee'; $canvas = '#e7f1f8'; $slip = '#f3faff'; $dash = '#b9d5e1';
    $text = "font-family:'DM Sans',Arial,Helvetica,sans-serif;";
    $display = "font-family:'Barlow Condensed','Arial Narrow',Arial,sans-serif;";
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $subject }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700&amp;family=DM+Sans:wght@400;700&amp;display=swap" rel="stylesheet">
    <style>
        @media (max-width: 480px) {
            .ayos-card { padding: 28px 20px !important; }
            .ayos-headline { font-size: 30px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:{{ $canvas }};">
<div style="display:none;max-height:0;overflow:hidden;">{{ $introLines[0] ?? '' }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="{{ $canvas }}" style="background:{{ $canvas }};">
    <tr>
        <td align="center" style="padding:32px 12px 40px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">
                <tr>
                    <td style="padding:0 4px 18px;">
                        <a href="{{ $siteUrl }}" style="text-decoration:none;{{ $text }}font-size:24px;font-weight:700;color:{{ $sky }};"><img src="{{ $siteUrl }}/images/email/ayos-logo.png" width="132" height="44" alt="AYOS" style="display:block;border:0;"></a>
                    </td>
                </tr>
                <tr>
                    <td class="ayos-card" bgcolor="#ffffff" style="padding:36px 32px;background:#ffffff;border:1px solid {{ $line }};border-radius:16px;">
                        <h1 class="ayos-headline" style="margin:0 0 18px;{{ $display }}font-size:34px;font-weight:700;line-height:1.08;text-transform:uppercase;color:{{ $ink }};">{{ $headline }}</h1>
                        <p style="margin:0 0 12px;{{ $text }}font-size:16px;line-height:1.6;color:{{ $ink }};">{{ $greeting }}</p>
                        @foreach ($introLines as $introLine)
                            <p style="margin:0 0 12px;{{ $text }}font-size:16px;line-height:1.6;color:{{ $body }};">{{ $introLine }}</p>
                        @endforeach
                        @if ($details)
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="{{ $slip }}" style="margin:12px 0 0;background:{{ $slip }};border:1px solid {{ $line }};border-radius:10px;border-collapse:separate;">
                                @foreach ($details as $label => $value)
                                    <tr>
                                        <td valign="top" style="padding:13px 8px 13px 18px;white-space:nowrap;{{ $text }}font-size:15px;line-height:1.4;color:{{ $muted }};{{ $loop->last ? '' : "border-bottom:1px dashed {$dash};" }}">{{ $label }}</td>
                                        <td valign="top" align="right" style="padding:13px 18px 13px 8px;{{ $text }}font-size:15px;font-weight:700;line-height:1.4;color:{{ $ink }};{{ $loop->last ? '' : "border-bottom:1px dashed {$dash};" }}">{{ $value }}</td>
                                    </tr>
                                @endforeach
                            </table>
                        @endif
                        @isset($actionText)
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0 0;">
                                <tr>
                                    <td bgcolor="{{ $orange }}" style="background:{{ $orange }};border-radius:999px;">
                                        <a href="{{ $actionUrl }}" style="display:inline-block;padding:15px 28px;{{ $text }}font-size:15px;font-weight:700;line-height:1.2;color:#ffffff;text-decoration:none;">{{ $actionText }}</a>
                                    </td>
                                </tr>
                            </table>
                        @endisset
                        @foreach ($outroLines as $outroLine)
                            <p style="margin:{{ $loop->first ? '24px' : '0' }} 0 8px;{{ $text }}font-size:14px;line-height:1.6;color:{{ $muted }};">{{ $outroLine }}</p>
                        @endforeach
                        @isset($actionText)
                            <p style="margin:20px 0 0;padding:16px 0 0;border-top:1px solid {{ $line }};{{ $text }}font-size:13px;line-height:1.6;color:{{ $muted }};">Button not working? Copy this link into your browser:<br><a href="{{ $actionUrl }}" style="color:{{ $sky }};word-break:break-all;">{{ $actionUrl }}</a></p>
                        @endisset
                    </td>
                </tr>
                <tr>
                    <td style="padding:22px 4px 0;{{ $text }}font-size:13px;line-height:1.7;color:{{ $body }};">
                        Kailangan mo? <strong style="color:{{ $sky }};">I-AYOS natin.</strong><br>
                        Questions? Reply to this email or write to <a href="mailto:{{ $supportEmail }}" style="color:{{ $sky }};">{{ $supportEmail }}</a>.<br>
                        You get this email because you have an AYOS account.
                        <a href="{{ $siteUrl }}/privacy" style="color:{{ $sky }};">Privacy</a> &middot; <a href="{{ $siteUrl }}/terms" style="color:{{ $sky }};">Terms</a>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
