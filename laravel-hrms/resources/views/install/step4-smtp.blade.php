@extends('layouts.installer')
@section('step_number', '4')

@section('content')
<h2 class="font-display text-xl font-semibold text-slate-900">Step 4: SMTP Mail Credentials</h2>
<p class="text-sm text-slate-600 mt-1 mb-6">Configure outbound SMTP and send a test email to verify delivery before saving your credentials.</p>

<form id="install-smtp-form" method="POST" action="{{ route('install.step4.save') }}" class="space-y-5">
    @csrf
    <div class="grid grid-cols-3 gap-4">
        <div class="col-span-2">
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Host</label>
            <input type="text" name="mail_host" value="{{ old('mail_host', 'smtp.mailgun.org') }}" required data-smtp-field class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Port</label>
            <input type="number" name="mail_port" value="{{ old('mail_port', 587) }}" required data-smtp-field class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
        </div>
    </div>
    <div class="grid grid-cols-2 gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Username</label>
            <input type="text" name="mail_username" value="{{ old('mail_username') }}" required data-smtp-field class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Password</label>
            <input type="password" name="mail_password" required data-smtp-field class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
    </div>
    <div class="grid grid-cols-3 gap-4">
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Encryption</label>
            <select name="mail_encryption" data-smtp-field class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
                <option value="tls" {{ old('mail_encryption', 'tls') === 'tls' ? 'selected' : '' }}>TLS</option>
                <option value="ssl" {{ old('mail_encryption') === 'ssl' ? 'selected' : '' }}>SSL</option>
                <option value="none" {{ old('mail_encryption') === 'none' ? 'selected' : '' }}>None</option>
            </select>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">From Email</label>
            <input type="email" name="mail_from_address" value="{{ old('mail_from_address', 'hr@company.com') }}" required data-smtp-field class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">From Name</label>
            <input type="text" name="mail_from_name" value="{{ old('mail_from_name') }}" placeholder="Company HR Team" required data-smtp-field class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
    </div>

    {{-- Live Test Email Verification Box --}}
    <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 space-y-3">
        <div>
            <div class="text-xs font-semibold text-slate-900">Verify SMTP With a Test Email</div>
            <p class="text-[11px] text-slate-500 mt-0.5">Enter an email address to receive a test message. Saving is unlocked only after the test email succeeds.</p>
        </div>
        <div class="flex flex-col sm:flex-row gap-2.5">
            <input id="install-test-email" type="email" placeholder="recipient@company.com" class="flex-1 px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
            <button id="install-send-test-btn" type="button" class="px-4 py-2 bg-slate-900 text-white text-xs font-medium rounded-md hover:bg-slate-800 whitespace-nowrap shrink-0">
                Send Test Email
            </button>
        </div>
        <div id="install-smtp-test-status" class="hidden text-xs rounded-md px-3 py-2 border"></div>
    </div>

    <div class="flex items-center justify-between pt-4 border-t border-slate-200">
        <a href="{{ route('install.step3') }}" class="text-sm text-slate-600 hover:text-slate-900">Back</a>
        <button id="install-save-smtp-btn" type="submit" disabled class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800 disabled:opacity-45 disabled:cursor-not-allowed">
            Save SMTP &amp; Continue
        </button>
    </div>
</form>

<script>
(function () {
    const form = document.getElementById('install-smtp-form');
    const testEmailInput = document.getElementById('install-test-email');
    const testBtn = document.getElementById('install-send-test-btn');
    const saveBtn = document.getElementById('install-save-smtp-btn');
    const statusBox = document.getElementById('install-smtp-test-status');
    const testEndpoint = @json(route('install.step4.test'));

    function setStatus(type, message) {
        statusBox.classList.remove('hidden', 'border-emerald-200', 'bg-emerald-50', 'text-emerald-800', 'border-red-200', 'bg-red-50', 'text-red-800', 'border-amber-200', 'bg-amber-50', 'text-amber-800');
        if (type === 'success') {
            statusBox.classList.add('border-emerald-200', 'bg-emerald-50', 'text-emerald-800');
        } else if (type === 'error') {
            statusBox.classList.add('border-red-200', 'bg-red-50', 'text-red-800');
        } else {
            statusBox.classList.add('border-amber-200', 'bg-amber-50', 'text-amber-800');
        }
        statusBox.textContent = message;
    }

    // Re-lock save button if any SMTP credential changes after testing
    form.querySelectorAll('[data-smtp-field]').forEach(function (el) {
        el.addEventListener('input', function () {
            if (!saveBtn.disabled) {
                saveBtn.disabled = true;
                setStatus('warn', 'SMTP fields changed. Please send a new test email before saving.');
            }
        });
        el.addEventListener('change', function () {
            if (!saveBtn.disabled) {
                saveBtn.disabled = true;
                setStatus('warn', 'SMTP fields changed. Please send a new test email before saving.');
            }
        });
    });

    testBtn.addEventListener('click', async function () {
        const testEmail = testEmailInput.value.trim();
        if (!testEmail) {
            setStatus('error', 'Please enter a recipient email address to send the test email.');
            testEmailInput.focus();
            return;
        }

        const fd = new FormData(form);
        fd.set('test_email', testEmail);

        testBtn.disabled = true;
        testBtn.textContent = 'Sending...';
        saveBtn.disabled = true;

        try {
            const res = await fetch(testEndpoint, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: fd
            });
            const data = await res.json();
            if (res.ok && data.ok) {
                saveBtn.disabled = false;
                setStatus('success', data.message || 'Test email delivered. You can now save.');
            } else {
                const errMsg = data.message || (data.errors ? Object.values(data.errors).flat().join(' ') : 'SMTP test failed.');
                setStatus('error', errMsg);
            }
        } catch (err) {
            setStatus('error', 'Network error while testing SMTP credentials.');
        } finally {
            testBtn.disabled = false;
            testBtn.textContent = 'Send Test Email';
        }
    });
})();
</script>
@endsection
