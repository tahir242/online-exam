<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>{{ $subject }}</title></head>
<body style="margin:0;background:#f8f9fa;font-family:Segoe UI,Arial,sans-serif;color:#16181A;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="padding:24px 0;">
<tr><td align="center">
<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="background:#ffffff;border:1px solid #ebebec;border-radius:12px;">
<tr><td style="background:{{ app(\App\Services\SettingsService::class)->get('branding.color_primary') }};color:#fff;padding:16px 24px;border-radius:12px 12px 0 0;font-weight:600;">{{ $appName }}</td></tr>
<tr><td style="padding:24px;font-size:15px;line-height:1.6;">{!! nl2br(e($body)) !!}</td></tr>
<tr><td style="padding:12px 24px;color:#7a7a7a;font-size:12px;border-top:1px solid #ebebec;">This is an automated message from {{ $appName }}.</td></tr>
</table>
</td></tr>
</table>
</body></html>
