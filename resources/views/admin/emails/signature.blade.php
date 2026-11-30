<div style="font-family:Arial,Helvetica,sans-serif;color:#333333;margin-top:24px;">
    @if($settings['signature_closing'])<p style="margin:0 0 16px;font-size:14px;">{{ $settings['signature_closing'] }}</p>@endif
    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width:600px;border-collapse:collapse;border:1px solid #e2e5e9;background:#ffffff;">
        <tr><td style="padding:20px 24px;background:#2e3b56;font-size:23px;font-weight:bold;color:#ffffff;"><span style="color:#ff8800;">Orbitlink</span> Solutions</td></tr>
        <tr><td style="padding:22px 24px;font-size:14px;line-height:1.7;">
            <strong style="font-size:17px;color:#333333;">{{ $settings['name'] }}</strong>
            @if($settings['signature_tagline'])<div style="margin-bottom:12px;color:#5f6368;">{{ $settings['signature_tagline'] }}</div>@endif
            @if($settings['signature_phone'])<div><strong>Call:</strong> <a href="tel:{{ preg_replace('/[^+0-9]/', '', $settings['signature_phone']) }}" style="color:#333333;text-decoration:none;">{{ $settings['signature_phone'] }}</a></div>@endif
            <div><strong>Email:</strong> <a href="mailto:{{ $settings['username'] }}" style="color:#333333;text-decoration:none;">{{ $settings['username'] }}</a></div>
            @if($settings['signature_address'])<div style="color:#5f6368;">{{ $settings['signature_address'] }}</div>@endif
            @if($settings['signature_website'])<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top:18px;"><tr><td bgcolor="#ff8800" style="border-radius:4px;padding:10px 18px;"><a href="{{ $settings['signature_website'] }}" style="color:#ffffff;font-size:14px;font-weight:bold;text-decoration:none;">Explore our products</a></td></tr></table>@endif
        </td></tr>
    </table>
</div>
