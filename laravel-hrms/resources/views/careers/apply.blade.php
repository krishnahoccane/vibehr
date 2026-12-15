@extends('layouts.public')
@section('title', "Apply: {$job->title} — " . $branding['company_name'])

@section('content')
<div class="mb-6">
    <a href="{{ route('careers.index') }}" class="text-xs font-medium text-blue-700 hover:underline">&larr; Back to all positions</a>
</div>

<div class="grid grid-cols-1 lg:grid-cols-5 gap-8">
    <div class="lg:col-span-2 space-y-6">
        <div class="bg-white border border-slate-200 rounded-lg p-6">
            <h1 class="font-display text-2xl font-bold text-slate-900">{{ $job->title }}</h1>
            <div class="text-xs text-slate-500 mt-2 flex flex-wrap gap-2">
                <span>{{ $job->department }}</span>
                <span>·</span>
                <span>{{ $job->location }}</span>
                <span>·</span>
                <span>{{ ucfirst($job->work_mode) }}</span>
            </div>
            @if($job->salary_range)
                <div class="mt-3 text-sm font-mono font-medium text-slate-900">{{ $job->salary_range }}</div>
            @endif
            <div class="mt-5 pt-5 border-t border-slate-200">
                <h2 class="font-display text-sm font-semibold text-slate-900 mb-2">Role Overview</h2>
                <p class="text-sm text-slate-600 whitespace-pre-line">{{ $job->description }}</p>
            </div>
            <div class="mt-5 pt-5 border-t border-slate-200">
                <h2 class="font-display text-sm font-semibold text-slate-900 mb-2">Requirements</h2>
                <p class="text-sm text-slate-600 whitespace-pre-line">{{ $job->requirements }}</p>
            </div>
        </div>
    </div>

    <div class="lg:col-span-3 bg-white border border-slate-200 rounded-lg p-8">
        <h2 class="font-display text-xl font-semibold text-slate-900">Candidate Application Form</h2>
        <p class="text-sm text-slate-500 mt-1 mb-6">Complete your profile and verify your mobile number via Firebase OTP to submit.</p>

        @if($errors->any())
            <div class="mb-5 px-4 py-3 border border-red-200 bg-red-50 text-red-800 text-sm rounded-md">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form id="application-form" method="POST" action="{{ route('careers.apply', $job->slug) }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            <input type="hidden" name="firebase_id_token" id="firebase_id_token" value="{{ old('firebase_id_token') }}">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Full Name</label>
                    <input type="text" name="full_name" value="{{ old('full_name') }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Email Address</label>
                    <input type="email" name="email" value="{{ old('email') }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                </div>
            </div>

            {{-- Mobile Number + Firebase OTP Verification Block --}}
            <div class="border border-slate-200 rounded-md p-4 bg-slate-50/70 space-y-3">
                <div class="flex items-center justify-between">
                    <label class="block text-xs font-semibold text-slate-800">Mobile Number (E.164 format, e.g. +14155552671)</label>
                    <span id="otp-status" class="text-xs font-medium text-amber-700">
                        {{ $firebaseConfig['enabled'] ? 'Verification Required' : 'OTP Optional' }}
                    </span>
                </div>
                <div class="flex gap-2">
                    <input type="tel" name="mobile_number" id="mobile_number" value="{{ old('mobile_number') }}" required placeholder="+14155552671" class="flex-1 px-3 py-2 border border-slate-300 bg-white rounded-md text-sm font-mono">
                    @if($firebaseConfig['enabled'])
                        <button type="button" id="send-otp-btn" class="px-4 py-2 bg-slate-900 text-white text-xs font-medium rounded-md hover:bg-slate-800 whitespace-nowrap">
                            Send OTP
                        </button>
                    @endif
                </div>
                <div id="recaptcha-container"></div>

                @if($firebaseConfig['enabled'])
                    <div id="otp-verify-row" class="hidden flex gap-2 pt-1">
                        <input type="text" id="otp_code" maxlength="6" placeholder="Enter 6-digit SMS code" class="flex-1 px-3 py-2 border border-slate-300 bg-white rounded-md text-sm font-mono">
                        <button type="button" id="verify-otp-btn" class="px-4 py-2 bg-emerald-700 text-white text-xs font-medium rounded-md hover:bg-emerald-800 whitespace-nowrap">
                            Verify Code
                        </button>
                    </div>
                    <p id="otp-feedback" class="text-xs text-slate-600"></p>
                @endif
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Years of Experience</label>
                    <input type="number" name="experience_years" min="0" max="50" value="{{ old('experience_years', 2) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Current Company</label>
                    <input type="text" name="current_company" value="{{ old('current_company') }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Expected Salary</label>
                    <input type="text" name="expected_salary" value="{{ old('expected_salary') }}" placeholder="$110,000" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Resume / CV (PDF, DOC, DOCX — max 5MB)</label>
                    <input type="file" name="resume" accept=".pdf,.doc,.docx" class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-md file:border file:border-slate-300 file:bg-white file:text-slate-700">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Portfolio / LinkedIn URL</label>
                    <input type="url" name="portfolio_url" value="{{ old('portfolio_url') }}" placeholder="https://..." class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Cover Note</label>
                <textarea name="cover_letter" rows="4" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">{{ old('cover_letter') }}</textarea>
            </div>

            <button type="submit" id="submit-application-btn" {{ $firebaseConfig['enabled'] ? 'disabled' : '' }}
                class="w-full py-2.5 px-5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800 disabled:bg-slate-300 disabled:cursor-not-allowed">
                Submit Application
            </button>
        </form>
    </div>
</div>

@if($firebaseConfig['enabled'])
<script src="https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js"></script>
<script src="https://www.gstatic.com/firebasejs/10.12.2/firebase-auth-compat.js"></script>
<script>
(function () {
    const config = @json($firebaseConfig);
    if (!config.apiKey || !config.projectId) {
        document.getElementById('otp-feedback').textContent = 'Firebase OTP is not configured yet in Admin Settings.';
        return;
    }

    firebase.initializeApp({
        apiKey: config.apiKey,
        authDomain: config.authDomain,
        projectId: config.projectId,
        storageBucket: config.storageBucket,
        messagingSenderId: config.messagingSenderId,
        appId: config.appId
    });

    const auth = firebase.auth();
    const verifier = new firebase.auth.RecaptchaVerifier('recaptcha-container', { size: 'invisible' });
    let confirmationResult = null;

    const sendBtn = document.getElementById('send-otp-btn');
    const verifyBtn = document.getElementById('verify-otp-btn');
    const verifyRow = document.getElementById('otp-verify-row');
    const feedback = document.getElementById('otp-feedback');
    const statusLabel = document.getElementById('otp-status');
    const submitBtn = document.getElementById('submit-application-btn');
    const tokenInput = document.getElementById('firebase_id_token');

    sendBtn.addEventListener('click', async function () {
        const phone = document.getElementById('mobile_number').value.trim();
        if (!phone.startsWith('+')) {
            feedback.textContent = 'Please enter mobile number in international E.164 format (e.g. +14155552671).';
            return;
        }
        sendBtn.disabled = true;
        feedback.textContent = 'Sending SMS verification code via Firebase...';
        try {
            confirmationResult = await auth.signInWithPhoneNumber(phone, verifier);
            verifyRow.classList.remove('hidden');
            feedback.textContent = 'OTP sent. Enter the 6-digit code received on your phone.';
        } catch (err) {
            feedback.textContent = 'Failed to send OTP: ' + (err.message || err);
            sendBtn.disabled = false;
        }
    });

    verifyBtn.addEventListener('click', async function () {
        const code = document.getElementById('otp_code').value.trim();
        if (!confirmationResult || code.length < 6) {
            feedback.textContent = 'Enter the 6-digit OTP code.';
            return;
        }
        verifyBtn.disabled = true;
        try {
            const cred = await confirmationResult.confirm(code);
            tokenInput.value = await cred.user.getIdToken();
            statusLabel.textContent = 'Verified via Firebase OTP';
            statusLabel.className = 'text-xs font-medium text-emerald-700';
            feedback.textContent = 'Mobile number verified. You may now submit your application.';
            verifyRow.classList.add('hidden');
            submitBtn.disabled = false;
        } catch (err) {
            feedback.textContent = 'Invalid OTP code. Please try again.';
            verifyBtn.disabled = false;
        }
    });
})();
</script>
@endif
@endsection
