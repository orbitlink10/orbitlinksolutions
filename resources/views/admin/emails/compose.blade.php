@php($composeAccount = $settings ?? app(\App\Services\Webmail::class)->settings())
<dialog id="composeMail" class="mail-compose-dialog" aria-labelledby="composeTitle">
    <div class="mail-compose-head"><strong id="composeTitle">New Message</strong><div class="compose-window-actions">
        <button type="button" class="mail-icon" id="composeMinimize" aria-label="Minimize compose" aria-expanded="true"><i class="fas fa-minus"></i></button>
        <button type="button" class="mail-icon" id="composeMaximize" aria-label="Expand compose" aria-pressed="false"><i class="fas fa-expand-alt"></i></button>
        <button type="button" class="mail-icon" onclick="document.getElementById('composeMail').close()" aria-label="Close compose"><i class="fas fa-times"></i></button>
    </div></div>
    <form method="POST" enctype="multipart/form-data" action="{{ route('admin.emails.send') }}" class="mail-compose-form">@csrf
        <div class="compose-from"><span>From</span><span class="compose-sender">{{ $composeAccount['name'] }} &lt;{{ $composeAccount['username'] }}&gt;</span><a href="{{ route('admin.emails.settings') }}" title="Change sender in Email Settings" aria-label="Change sender in Email Settings"><i class="fas fa-caret-down"></i></a></div>
        <div class="compose-address-row"><label for="mailTo">To</label><input id="mailTo" type="email" name="to" required value="{{ old('to', $replyTo ?? '') }}">
            <button type="button" class="compose-text-button" data-address-toggle="composeCc" aria-controls="composeCc" aria-expanded="{{ old('cc') ? 'true' : 'false' }}">Cc</button>
            <button type="button" class="compose-text-button" data-address-toggle="composeBcc" aria-controls="composeBcc" aria-expanded="{{ old('bcc') ? 'true' : 'false' }}">Bcc</button>
        </div>
        <div class="compose-address-row" id="composeCc" @if(!old('cc')) hidden @endif><label for="mailCc">Cc</label><input id="mailCc" type="email" name="cc" value="{{ old('cc') }}"></div>
        <div class="compose-address-row" id="composeBcc" @if(!old('bcc')) hidden @endif><label for="mailBcc">Bcc</label><input id="mailBcc" type="email" name="bcc" value="{{ old('bcc') }}"></div>
        <label class="sr-only" for="mailSubject">Subject</label><input id="mailSubject" class="compose-subject" name="subject" placeholder="Subject" required maxlength="998" value="{{ old('subject', $replySubject ?? '') }}">
        <label class="sr-only" for="mailBody">Message</label><textarea id="mailBody" name="body" required>{{ old('body', $draftBody ?? '') }}</textarea>
        @if($composeAccount['signature_enabled'] === '1')
            <details class="compose-signature"><summary>Branded email layout and footer</summary>@include('admin.emails.signature', ['settings' => $composeAccount, 'body' => 'Your composed message will appear here.'])</details>
        @endif
        <input id="mailFiles" type="file" name="attachments[]" multiple hidden aria-label="Attachments (up to 10 files, 10 MB each)">
        <div id="composeAttachments" class="compose-attachments" aria-live="polite"></div>
        <div class="mail-compose-actions"><button class="mail-send" name="intent" value="send">Send</button><button type="button" class="mail-icon" id="composeAttach" title="Attach files (up to 10 files, 10 MB each)" aria-label="Attach files"><i class="fas fa-paperclip"></i></button><button class="compose-text-button compose-save" name="intent" value="draft">Save draft</button><button type="button" class="mail-icon compose-discard" id="composeDiscard" title="Discard message" aria-label="Discard message"><i class="far fa-trash-alt"></i></button></div>
    </form>
</dialog>
<script>
(function () {
    const dialog = document.getElementById('composeMail');
    const form = dialog.querySelector('form');
    const files = document.getElementById('mailFiles');
    const attachments = document.getElementById('composeAttachments');
    const minimize = document.getElementById('composeMinimize');
    const maximize = document.getElementById('composeMaximize');
    dialog.querySelectorAll('[data-address-toggle]').forEach(button => {
        button.addEventListener('click', () => {
            const row = document.getElementById(button.dataset.addressToggle);
            row.hidden = !row.hidden;
            button.setAttribute('aria-expanded', String(!row.hidden));
            if (!row.hidden) row.querySelector('input').focus();
        });
    });
    minimize.addEventListener('click', () => {
        const minimized = dialog.classList.toggle('compose-minimized');
        minimize.setAttribute('aria-expanded', String(!minimized));
        minimize.setAttribute('aria-label', minimized ? 'Restore compose' : 'Minimize compose');
    });
    maximize.addEventListener('click', () => {
        dialog.classList.remove('compose-minimized');
        minimize.setAttribute('aria-expanded', 'true');
        minimize.setAttribute('aria-label', 'Minimize compose');
        const expanded = dialog.classList.toggle('compose-expanded');
        maximize.setAttribute('aria-pressed', String(expanded));
        maximize.setAttribute('aria-label', expanded ? 'Restore compose size' : 'Expand compose');
    });
    document.getElementById('composeAttach').addEventListener('click', () => files.click());
    files.addEventListener('change', () => {
        const selected = Array.from(files.files);
        attachments.textContent = selected.length > 10 || selected.some(file => file.size > 10 * 1024 * 1024)
            ? 'Choose up to 10 files, no larger than 10 MB each.' : selected.map(file => file.name).join(' · ');
    });
    form.addEventListener('submit', event => {
        if (files.files.length > 10 || Array.from(files.files).some(file => file.size > 10 * 1024 * 1024)) {
            event.preventDefault();
            attachments.textContent = 'Choose up to 10 files, no larger than 10 MB each.';
        }
    });
    document.getElementById('composeDiscard').addEventListener('click', () => {
        form.querySelectorAll('input:not([type=hidden]), textarea').forEach(field => { field.value = ''; });
        attachments.textContent = '';
        dialog.querySelectorAll('[data-address-toggle]').forEach(button => {
            document.getElementById(button.dataset.addressToggle).hidden = true;
            button.setAttribute('aria-expanded', 'false');
        });
        dialog.close();
    });
    @if($errors->any() || old('body'))
    dialog.showModal();
    @endif
})();
</script>
