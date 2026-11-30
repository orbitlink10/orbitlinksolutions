@extends('layouts.appbar')
@section('content')
<div class="content-wrapper p-4">
    <div class="d-flex justify-content-between align-items-center mb-4"><h1>Settings · Emails</h1><a href="{{ route('admin.emails.index') }}" class="btn btn-outline-primary">Open mailbox</a></div>
    @include('admin.emails.notices')
    <div class="card"><div class="card-body">
        <h4>Secure SSL/TLS mail account</h4>
        <p class="text-muted">Send through SMTP and receive through IMAP. Both connections use authenticated SSL/TLS with certificate verification.</p>
        <form method="POST" action="{{ route('admin.emails.settings.save') }}" autocomplete="off">@csrf
            <div class="row">
                @foreach(['username' => 'Email address / username', 'name' => 'Sender name', 'imap_host' => 'Incoming server (IMAP)', 'imap_port' => 'IMAP SSL port', 'smtp_host' => 'Outgoing server (SMTP)', 'smtp_port' => 'SMTP SSL port', 'sent_folder' => 'Sent folder path', 'drafts_folder' => 'Drafts folder path', 'trash_folder' => 'Trash folder path'] as $key => $label)
                <div class="col-md-6 form-group"><label for="{{ $key }}">{{ $label }}</label><input required class="form-control" id="{{ $key }}" name="{{ $key }}" type="{{ str_ends_with($key, '_port') ? 'number' : ($key === 'username' ? 'email' : 'text') }}" value="{{ old($key, $settings[$key]) }}"></div>
                @endforeach
                <div class="col-md-6 form-group"><label for="password">Account password</label><input class="form-control" type="password" id="password" name="password" autocomplete="new-password"><small class="text-muted">{{ $configured ? 'Password saved. Leave blank to keep it.' : 'Enter the email account password to enable sending and receiving.' }} Stored encrypted.</small></div>
            </div>
            <p class="text-muted">Recommended defaults: IMAP 993 and SMTP 465. POP3 995 is available on your provider; this mailbox uses IMAP to keep messages and folders synchronized. Folder paths must match those on your server.</p>
            <button class="btn btn-primary">Save Email Settings</button>
            <hr><h4>Default email signature</h4>
            <input type="hidden" name="signature_enabled" value="0">
            <label class="d-block mb-3"><input type="checkbox" name="signature_enabled" value="1" @checked(old('signature_enabled', $settings['signature_enabled']) === '1')> Add this signature to outgoing emails and replies</label>
            <div class="row">
                @foreach(['signature_closing' => 'Sign-off', 'signature_tagline' => 'Tagline', 'signature_phone' => 'Phone', 'signature_address' => 'Address', 'signature_website' => 'Website button URL'] as $key => $label)
                    <div class="form-group col-md-6"><label for="{{ $key }}">{{ $label }}</label><input class="form-control" id="{{ $key }}" name="{{ $key }}" type="{{ $key === 'signature_website' ? 'url' : 'text' }}" value="{{ old($key, $settings[$key]) }}"></div>
                @endforeach
            </div>
            <p class="text-muted">Your message appears inside the branded card. Contact details, website and address appear in the footer below it. The sender name and email follow the account settings above. Changes apply when a message is sent.</p>
            <div class="mb-4">@include('admin.emails.signature')</div>
            <button class="btn btn-primary">Save Email Settings</button>
            <a href="{{ route('admin.settings') }}" class="btn btn-light">General Settings</a>
        </form>
    </div></div>
</div>
@endsection
