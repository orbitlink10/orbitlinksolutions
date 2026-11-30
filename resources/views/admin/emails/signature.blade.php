<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse;background:#eaeced;font-family:Arial,Helvetica,sans-serif;color:#333333;">
<tr><td align="center" style="padding:32px 16px 0;">
    <table id="email-message-card" role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:600px;border-collapse:collapse;border:1px solid #e2e5e9;background:#ffffff;text-align:left;">
        <tr><td style="padding:20px 24px;background:#2e3b56;font-size:23px;font-weight:bold;color:#ffffff;"><span style="color:#ff8800;">Orbitlink</span> Solutions</td></tr>
        <tr><td style="padding:22px 24px;font-size:14px;line-height:1.7;">
            <div id="email-message" style="white-space:pre-wrap;overflow-wrap:anywhere;">{{ $body ?? 'Your composed message will appear here.' }}</div>
            @if($settings['signature_closing'])<p style="margin:24px 0 0;font-size:14px;">{{ $settings['signature_closing'] }}<br>{{ $settings['name'] }}</p>@endif
            @if($settings['signature_website'])<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:18px;"><tr><td bgcolor="#ff8800" style="border-radius:4px;padding:10px 18px;"><a href="{{ $settings['signature_website'] }}" style="color:#ffffff;font-size:14px;font-weight:bold;text-decoration:none;">Explore our products</a></td></tr></table>@endif
        </td></tr>
    </table>
</td></tr>
<tr><td align="center" style="padding:24px 16px 32px;">
    <table id="email-footer" role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:600px;border-collapse:collapse;text-align:center;">
        <tr><td style="font-size:12px;line-height:1.8;color:#757575;">
            <div>Need help? Reply to this email and our team will get back to you.</div>
            <div style="margin-top:16px;">&copy; {{ now('Africa/Nairobi')->year }} {{ $settings['name'] }}@if($settings['signature_address']) &middot; {{ $settings['signature_address'] }}@endif</div>
            @if($settings['signature_tagline'])<div>{{ $settings['signature_tagline'] }}</div>@endif
            <div>
                @if($settings['signature_phone'])<a href="tel:{{ preg_replace('/[^+0-9]/', '', $settings['signature_phone']) }}" style="color:#757575;text-decoration:none;">{{ $settings['signature_phone'] }}</a> &middot; @endif
                <a href="mailto:{{ $settings['username'] }}" style="color:#757575;">{{ $settings['username'] }}</a>
            </div>
            @if($settings['signature_website'])<div><a href="{{ $settings['signature_website'] }}" style="color:#0b57d0;">{{ $settings['signature_website'] }}</a></div>@endif
        </td></tr>
    </table>
</td></tr>
</table>
