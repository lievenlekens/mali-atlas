<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#F4F5F7;font-family:Poppins,Arial,sans-serif;color:#1d2b36">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4F5F7;padding:32px 12px"><tr><td align="center">
<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:14px;border:1px solid #e3e6ea">
<tr><td style="background:#013047;border-radius:14px 14px 0 0;padding:22px 32px;font-size:20px;font-weight:600;color:#ffffff;letter-spacing:-0.3px">atlas<span style="color:#DBBF79">.</span> <span style="font-size:12px;font-weight:400;color:#cfd8de">by mali media group<span style="color:#DBBF79">.</span></span></td></tr>
<tr><td style="padding:32px;font-size:15px;line-height:1.6">
<p style="margin:0 0 16px">{{ __('atlas.mail_hello', ['name' => $user->name]) }}</p>
<p style="margin:0 0 16px">{{ $type === 'invite' ? __('atlas.invite_intro') : __('atlas.reset_intro') }}</p>
@if ($type === 'invite')<p style="margin:0 0 24px">{{ __('atlas.invite_action') }}</p>@endif
<p style="margin:0 0 28px"><a href="{{ $url }}" style="display:inline-block;background:#DBBF79;color:#013047;font-weight:600;text-decoration:none;padding:12px 22px;border-radius:8px">{{ $type === 'invite' ? __('atlas.invite_button') : __('atlas.reset_button') }}</a></p>
<p style="margin:0 0 6px;font-size:12px;color:#6b7780">{{ __('atlas.mail_link_fallback') }}</p>
<p style="margin:0 0 24px;font-size:12px;word-break:break-all"><a href="{{ $url }}" style="color:#007BB0">{{ $url }}</a></p>
<p style="margin:0;font-size:12px;color:#6b7780">{{ __('atlas.mail_ignore') }}</p>
</td></tr>
<tr><td style="padding:16px 32px;border-top:1px solid #e3e6ea;font-size:12px;color:#6b7780">Mali Media Group · atlas.malimedia.be</td></tr>
</table></td></tr></table>
</body></html>
