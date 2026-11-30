<dialog id="composeMail" class="mail-compose-dialog">
    <div class="mail-compose-head"><strong>New Message</strong><button type="button" class="mail-icon" onclick="document.getElementById('composeMail').close()" aria-label="Close compose">✕</button></div>
    <form method="POST" enctype="multipart/form-data" action="{{ route('admin.emails.send') }}" class="mail-compose-form">@csrf
        <label for="mailTo">To</label><input id="mailTo" type="email" name="to" required value="{{ old('to', $replyTo ?? '') }}">
        <label for="mailCc">Cc</label><input id="mailCc" type="email" name="cc" value="{{ old('cc') }}">
        <label for="mailBcc">Bcc</label><input id="mailBcc" type="email" name="bcc" value="{{ old('bcc') }}">
        <label for="mailSubject">Subject</label><input id="mailSubject" name="subject" required maxlength="998" value="{{ old('subject', $replySubject ?? '') }}">
        <label class="sr-only" for="mailBody">Message</label><textarea id="mailBody" name="body" required>{{ old('body', $draftBody ?? '') }}</textarea>
        <label for="mailFiles"><i class="fas fa-paperclip"></i> Attachments (up to 10 files, 10 MB each)</label><input id="mailFiles" type="file" name="attachments[]" multiple>
        <div class="mail-compose-actions"><button class="mail-send" name="intent" value="send">Send <i class="fas fa-paper-plane ml-2"></i></button><button class="btn btn-light" name="intent" value="draft">Save draft</button></div>
    </form>
</dialog>
@if($errors->any() || old('body'))
<script>document.getElementById('composeMail').showModal();</script>
@endif
