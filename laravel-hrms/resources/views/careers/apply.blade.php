@extends('layouts.public')
@section('title', "Apply: {$job->title} — " . $branding['company_name'])

@php
    $countryCodes = [
        ['code' => '+91', 'iso' => 'IN', 'name' => 'India'],
        ['code' => '+1', 'iso' => 'US', 'name' => 'United States'],
        ['code' => '+44', 'iso' => 'GB', 'name' => 'United Kingdom'],
        ['code' => '+971', 'iso' => 'AE', 'name' => 'United Arab Emirates'],
        ['code' => '+1', 'iso' => 'CA', 'name' => 'Canada'],
        ['code' => '+61', 'iso' => 'AU', 'name' => 'Australia'],
        ['code' => '+65', 'iso' => 'SG', 'name' => 'Singapore'],
        ['code' => '+49', 'iso' => 'DE', 'name' => 'Germany'],
        ['code' => '+33', 'iso' => 'FR', 'name' => 'France'],
        ['code' => '+966', 'iso' => 'SA', 'name' => 'Saudi Arabia'],
        ['code' => '+974', 'iso' => 'QA', 'name' => 'Qatar'],
        ['code' => '+965', 'iso' => 'KW', 'name' => 'Kuwait'],
        ['code' => '+968', 'iso' => 'OM', 'name' => 'Oman'],
        ['code' => '+973', 'iso' => 'BH', 'name' => 'Bahrain'],
        ['code' => '+60', 'iso' => 'MY', 'name' => 'Malaysia'],
        ['code' => '+63', 'iso' => 'PH', 'name' => 'Philippines'],
        ['code' => '+62', 'iso' => 'ID', 'name' => 'Indonesia'],
        ['code' => '+66', 'iso' => 'TH', 'name' => 'Thailand'],
        ['code' => '+84', 'iso' => 'VN', 'name' => 'Vietnam'],
        ['code' => '+81', 'iso' => 'JP', 'name' => 'Japan'],
        ['code' => '+82', 'iso' => 'KR', 'name' => 'South Korea'],
        ['code' => '+86', 'iso' => 'CN', 'name' => 'China'],
        ['code' => '+852', 'iso' => 'HK', 'name' => 'Hong Kong'],
        ['code' => '+31', 'iso' => 'NL', 'name' => 'Netherlands'],
        ['code' => '+353', 'iso' => 'IE', 'name' => 'Ireland'],
        ['code' => '+41', 'iso' => 'CH', 'name' => 'Switzerland'],
        ['code' => '+46', 'iso' => 'SE', 'name' => 'Sweden'],
        ['code' => '+34', 'iso' => 'ES', 'name' => 'Spain'],
        ['code' => '+39', 'iso' => 'IT', 'name' => 'Italy'],
        ['code' => '+48', 'iso' => 'PL', 'name' => 'Poland'],
        ['code' => '+351', 'iso' => 'PT', 'name' => 'Portugal'],
        ['code' => '+64', 'iso' => 'NZ', 'name' => 'New Zealand'],
        ['code' => '+55', 'iso' => 'BR', 'name' => 'Brazil'],
        ['code' => '+52', 'iso' => 'MX', 'name' => 'Mexico'],
        ['code' => '+27', 'iso' => 'ZA', 'name' => 'South Africa'],
        ['code' => '+234', 'iso' => 'NG', 'name' => 'Nigeria'],
        ['code' => '+254', 'iso' => 'KE', 'name' => 'Kenya'],
        ['code' => '+20', 'iso' => 'EG', 'name' => 'Egypt'],
        ['code' => '+90', 'iso' => 'TR', 'name' => 'Turkey'],
        ['code' => '+972', 'iso' => 'IL', 'name' => 'Israel'],
        ['code' => '+92', 'iso' => 'PK', 'name' => 'Pakistan'],
        ['code' => '+880', 'iso' => 'BD', 'name' => 'Bangladesh'],
        ['code' => '+94', 'iso' => 'LK', 'name' => 'Sri Lanka'],
        ['code' => '+977', 'iso' => 'NP', 'name' => 'Nepal'],
    ];
    $prefillMobileRaw = $mobileFieldKey ? (string) ($prefill[$mobileFieldKey] ?? '') : '';
    $rawQueryCountryCode = request()->query('country_code', '+91');
    $defaultCountryCode = is_string($rawQueryCountryCode) && preg_match('/^\+\d{1,4}$/', trim($rawQueryCountryCode))
        ? trim($rawQueryCountryCode)
        : '+91';
    if ($prefillMobileRaw !== '' && str_starts_with($prefillMobileRaw, '+')) {
        $sortedCountryCodes = $countryCodes;
        usort($sortedCountryCodes, static fn ($a, $b) => strlen($b['code']) <=> strlen($a['code']));
        foreach ($sortedCountryCodes as $ccItem) {
            if (str_starts_with($prefillMobileRaw, $ccItem['code'])) {
                $defaultCountryCode = $ccItem['code'];
                break;
            }
        }
    }
    $rawOldCountryCode = old('country_code', $defaultCountryCode);
    $selectedCountryCode = is_string($rawOldCountryCode) ? $rawOldCountryCode : $defaultCountryCode;
    $rawOldLocal = old('local_mobile_number', '');
    $prefillLocalMobile = is_string($rawOldLocal) ? $rawOldLocal : '';
    if ($prefillLocalMobile === '' && $prefillMobileRaw !== '') {
        $prefillLocalMobile = str_starts_with($prefillMobileRaw, $selectedCountryCode)
            ? ltrim(substr($prefillMobileRaw, strlen($selectedCountryCode)))
            : $prefillMobileRaw;
    }
@endphp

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
        <h2 class="font-display text-xl font-semibold text-slate-900">{{ $applicationForm?->name ?? 'Candidate Application Form' }}</h2>
        <p class="text-sm text-slate-500 mt-1 mb-6">
            @if(!empty($applicationForm?->description))
                {{ $applicationForm->description }}
            @else
                All fields marked with <span class="text-red-600">*</span> are required. Verify your mobile number via OTP to submit.
            @endif
        </p>

        @if($errors->any())
            <div class="mb-5 px-4 py-3 border border-red-200 bg-red-50 text-red-800 text-sm rounded-md">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form id="application-form" method="POST" action="{{ route('careers.apply', $job->slug) }}" enctype="multipart/form-data" class="space-y-5">
            @csrf
            @if($mobileFieldKey)
                <input type="hidden" name="firebase_id_token" id="firebase_id_token" value="{{ old('firebase_id_token') }}">
                <input type="hidden" name="mobile_number" id="mobile_number" value="{{ old('mobile_number', $prefillMobileRaw) }}">
            @endif

            <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                @foreach($formFields as $field)
                    @php
                        $fKey = (string) ($field['key'] ?? '');
                        if ($fKey === '') {
                            continue;
                        }
                        $fLabel = (string) ($field['label'] ?? $fKey);
                        $fType = (string) ($field['type'] ?? 'text');
                        $fReq = ! empty($field['required']);
                        $fHidden = ! empty($field['hidden']);
                        $fVal = old("fields.{$fKey}", $prefill[$fKey] ?? ($field['default_value'] ?? ''));
                        $fOpts = array_values(array_filter(array_map('trim', explode(',', (string) ($field['options'] ?? '')))));
                        $fColClass = \App\Services\FormWorkflowEngine::fieldWidthColClass($field, $fKey === $mobileFieldKey);
                    @endphp

                    @if($fHidden)
                        @if($fType !== 'file')
                            <input type="hidden" name="fields[{{ $fKey }}]" value="{{ $fVal }}">
                        @endif
                    @elseif($fKey === $mobileFieldKey)
                        <div class="{{ $fColClass }} border border-slate-200 rounded-md p-4 bg-slate-50/70 space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <label for="local_mobile_number" class="block text-xs font-semibold text-slate-800">
                                    {{ $fLabel }} @if($fReq || $otpRequired)<span class="text-red-600">*</span>@endif
                                </label>
                                <span id="otp-status" class="text-xs font-medium {{ $otpRequired ? 'text-amber-700' : 'text-slate-500' }}">
                                    {{ $otpRequired ? 'Verification Required' : 'OTP Optional' }}
                                </span>
                            </div>

                            <div class="flex flex-col sm:flex-row gap-2">
                                <select name="country_code" id="country_code" {{ ($fReq || $otpRequired) ? 'required' : '' }} aria-label="Country ISD Code" class="sm:w-44 px-3 py-2 border border-slate-300 bg-white rounded-md text-sm font-mono text-slate-800">
                                    @foreach($countryCodes as $c)
                                        <option value="{{ $c['code'] }}" @selected($selectedCountryCode === $c['code'] && ($c['iso'] !== 'CA' || old('country_code') === null))>
                                            {{ $c['iso'] }} ({{ $c['code'] }}) — {{ $c['name'] }}
                                        </option>
                                    @endforeach
                                </select>
                                <input type="tel" name="local_mobile_number" id="local_mobile_number" value="{{ $prefillLocalMobile }}" {{ ($fReq || $otpRequired) ? 'required' : '' }} inputmode="numeric" placeholder="9876543210" class="flex-1 px-3 py-2 border border-slate-300 bg-white rounded-md text-sm font-mono">
                                @if($otpRequired)
                                    <button type="button" id="send-otp-btn" class="px-4 py-2 bg-slate-900 text-white text-xs font-medium rounded-md hover:bg-slate-800 whitespace-nowrap">
                                        Send OTP
                                    </button>
                                @endif
                                <span id="mobile-verified-badge" class="hidden inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-semibold rounded-md whitespace-nowrap">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                        <path fill-rule="evenodd" d="M16.704 5.29a1 1 0 010 1.414l-7.25 7.25a1 1 0 01-1.414 0l-3.25-3.25a1 1 0 011.414-1.414l2.543 2.543 6.543-6.543a1 1 0 011.414 0z" clip-rule="evenodd" />
                                    </svg>
                                    Verified
                                </span>
                            </div>
                            <div id="recaptcha-container"></div>

                            @if($otpRequired)
                                <div id="otp-verify-row" class="hidden flex gap-2 pt-1">
                                    <input type="text" id="otp_code" maxlength="6" inputmode="numeric" placeholder="Enter 6-digit SMS code" class="flex-1 px-3 py-2 border border-slate-300 bg-white rounded-md text-sm font-mono">
                                    <button type="button" id="verify-otp-btn" class="px-4 py-2 bg-emerald-700 text-white text-xs font-medium rounded-md hover:bg-emerald-800 whitespace-nowrap">
                                        Verify Code
                                    </button>
                                </div>
                                <p id="otp-feedback" class="text-xs text-slate-600"></p>
                            @endif
                        </div>
                    @else
                        <div class="{{ $fColClass }}">
                            <label for="fld_{{ $fKey }}" class="block text-xs font-medium text-slate-700 mb-1">
                                {{ $fLabel }}
                                @if($fReq)<span class="text-red-600">*</span>@else<span class="text-slate-400 font-normal">(Optional)</span>@endif
                            </label>
                            @if($fType === 'textarea')
                                <textarea id="fld_{{ $fKey }}" name="fields[{{ $fKey }}]" rows="3" {{ $fReq ? 'required' : '' }} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">{{ $fVal }}</textarea>
                            @elseif($fType === 'select')
                                <select id="fld_{{ $fKey }}" name="fields[{{ $fKey }}]" {{ $fReq ? 'required' : '' }} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
                                    <option value="">-- Select --</option>
                                    @foreach($fOpts as $opt)
                                        <option value="{{ $opt }}" {{ $fVal === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                    @endforeach
                                </select>
                            @elseif($fType === 'checkbox')
                                <label class="inline-flex items-center gap-2 text-sm text-slate-700 pt-1">
                                    <input type="checkbox" id="fld_{{ $fKey }}" name="fields[{{ $fKey }}]" value="Yes" {{ $fVal === 'Yes' ? 'checked' : '' }} {{ $fReq ? 'required' : '' }} class="rounded border-slate-300">
                                    <span>Yes / Confirmed</span>
                                </label>
                            @elseif($fType === 'file')
                                @php
                                    $fExts = \App\Services\FormWorkflowEngine::allowedFileExtensionsForField($field);
                                    $fAccept = '.' . implode(',.', $fExts);
                                @endphp
                                <input type="file" id="fld_{{ $fKey }}" name="fields[{{ $fKey }}]" accept="{{ $fAccept }}" {{ $fReq ? 'required' : '' }} class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-md file:border file:border-slate-300 file:bg-white file:text-slate-700">
                                <p class="text-[11px] text-slate-500 mt-1">Accepted: {{ strtoupper(implode(', ', $fExts)) }} (max 10 MB)</p>
                            @else
                                <input type="{{ $fType === 'phone' ? 'tel' : $fType }}" id="fld_{{ $fKey }}" name="fields[{{ $fKey }}]" value="{{ $fVal }}" {{ $fReq ? 'required' : '' }} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                            @endif
                        </div>
                    @endif
                @endforeach
            </div>

            @php
                $submitBtnLabel = $applicationForm?->submissionSettings()['submit_button_label'] ?? 'Submit Application';
            @endphp
            <button type="submit" id="submit-application-btn" {{ $otpRequired ? 'disabled' : '' }}
                class="w-full py-2.5 px-5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800 disabled:bg-slate-300 disabled:cursor-not-allowed">
                {{ $submitBtnLabel ?: 'Submit Application' }}
            </button>
        </form>
    </div>
</div>

@if($otpRequired)
<script src="https://www.gstatic.com/firebasejs/10.12.2/firebase-app-compat.js"></script>
<script src="https://www.gstatic.com/firebasejs/10.12.2/firebase-auth-compat.js"></script>
@endif

<script>
(function () {
    const otpEnabled = @json((bool) $otpRequired);
    const config = @json($firebaseConfig);
    const checkMobileUrl = @json(route('careers.check_mobile'));
    const csrfToken = @json(csrf_token());

    const countrySelect = document.getElementById('country_code');
    const localInput = document.getElementById('local_mobile_number');
    const hiddenMobileInput = document.getElementById('mobile_number');
    const sendBtn = document.getElementById('send-otp-btn');
    const verifiedBadge = document.getElementById('mobile-verified-badge');
    const verifyBtn = document.getElementById('verify-otp-btn');
    const verifyRow = document.getElementById('otp-verify-row');
    const feedback = document.getElementById('otp-feedback');
    const statusLabel = document.getElementById('otp-status');
    const submitBtn = document.getElementById('submit-application-btn');
    const tokenInput = document.getElementById('firebase_id_token');

    const sessionVerifiedPhones = new Set();
    let checkTimer = null;
    let lastCheckedPhone = '';
    let auth = null;
    let verifier = null;
    let confirmationResult = null;

    function buildFullPhone() {
        const code = (countrySelect ? countrySelect.value : '').replace(/[^\d+]/g, '');
        const digits = (localInput ? localInput.value : '').replace(/\D+/g, '');
        const full = code && digits ? (code.startsWith('+') ? code : '+' + code) + digits : '';
        if (hiddenMobileInput) {
            hiddenMobileInput.value = full;
        }
        return full;
    }

    function setVerifiedUi(isVerified, message) {
        if (isVerified) {
            if (sendBtn) sendBtn.classList.add('hidden');
            if (verifiedBadge) verifiedBadge.classList.remove('hidden');
            if (verifyRow) verifyRow.classList.add('hidden');
            if (statusLabel) {
                statusLabel.textContent = 'Verified';
                statusLabel.className = 'text-xs font-medium text-emerald-700';
            }
            if (feedback && message) {
                feedback.textContent = message;
            }
            if (submitBtn) submitBtn.disabled = false;
        } else {
            if (verifiedBadge) verifiedBadge.classList.add('hidden');
            if (sendBtn) {
                sendBtn.classList.remove('hidden');
                sendBtn.disabled = false;
            }
            if (statusLabel) {
                statusLabel.textContent = otpEnabled ? 'Verification Required' : 'OTP Optional';
                statusLabel.className = otpEnabled
                    ? 'text-xs font-medium text-amber-700'
                    : 'text-xs font-medium text-slate-500';
            }
            if (submitBtn) submitBtn.disabled = otpEnabled;
        }
    }

    async function checkAlreadyVerified() {
        const fullPhone = buildFullPhone();
        if (!fullPhone || !/^\+\d{7,16}$/.test(fullPhone)) {
            lastCheckedPhone = '';
            setVerifiedUi(false);
            if (verifyRow) verifyRow.classList.add('hidden');
            if (feedback) feedback.textContent = '';
            return;
        }

        if (sessionVerifiedPhones.has(fullPhone)) {
            setVerifiedUi(true, 'Mobile number is already verified.');
            return;
        }

        if (fullPhone === lastCheckedPhone) {
            return;
        }
        lastCheckedPhone = fullPhone;

        try {
            const response = await fetch(checkMobileUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    country_code: countrySelect ? countrySelect.value : '',
                    local_mobile_number: localInput ? localInput.value : '',
                    mobile_number: fullPhone
                })
            });

            if (!response.ok) return;
            const data = await response.json();
            if (buildFullPhone() !== fullPhone) return;

            if (data.verified) {
                sessionVerifiedPhones.add(fullPhone);
                setVerifiedUi(true, 'This mobile number is already verified. You can submit your application directly.');
            } else {
                if (tokenInput) tokenInput.value = '';
                setVerifiedUi(false);
                if (feedback) feedback.textContent = '';
            }
        } catch (_err) {
            // Silently ignore transient lookup failures; user can still verify via OTP.
        }
    }

    function scheduleCheck() {
        buildFullPhone();
        if (checkTimer) clearTimeout(checkTimer);
        checkTimer = setTimeout(checkAlreadyVerified, 250);
    }

    if (countrySelect) {
        countrySelect.addEventListener('change', function () {
            lastCheckedPhone = '';
            checkAlreadyVerified();
        });
    }
    if (localInput) {
        localInput.addEventListener('input', scheduleCheck);
        localInput.addEventListener('blur', checkAlreadyVerified);
    }

    if (hiddenMobileInput && hiddenMobileInput.value && localInput && !localInput.value) {
        const existing = hiddenMobileInput.value.trim();
        const code = countrySelect ? countrySelect.value : '';
        if (code && existing.startsWith(code)) {
            localInput.value = existing.slice(code.length);
        }
    }

    buildFullPhone();
    if (localInput && localInput.value.trim() !== '') {
        checkAlreadyVerified();
    }

    if (!otpEnabled) {
        return;
    }

    if (!config.apiKey || !config.projectId || typeof firebase === 'undefined') {
        if (feedback) {
            feedback.textContent = 'Firebase OTP is not configured yet in Admin Settings.';
        }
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

    auth = firebase.auth();
    verifier = new firebase.auth.RecaptchaVerifier('recaptcha-container', { size: 'invisible' });

    if (sendBtn) {
        sendBtn.addEventListener('click', async function () {
            const phone = buildFullPhone();
            if (!/^\+\d{7,16}$/.test(phone)) {
                if (feedback) feedback.textContent = 'Please select a country code and enter a valid mobile number.';
                return;
            }
            sendBtn.disabled = true;
            if (feedback) feedback.textContent = 'Sending SMS verification code via Firebase...';
            try {
                confirmationResult = await auth.signInWithPhoneNumber(phone, verifier);
                if (verifyRow) verifyRow.classList.remove('hidden');
                if (feedback) feedback.textContent = 'OTP sent to ' + phone + '. Enter the 6-digit code received on your phone.';
            } catch (err) {
                if (feedback) feedback.textContent = 'Failed to send OTP: ' + (err.message || err);
                sendBtn.disabled = false;
            }
        });
    }

    if (verifyBtn) {
        verifyBtn.addEventListener('click', async function () {
            const codeInput = document.getElementById('otp_code');
            const code = codeInput ? codeInput.value.trim() : '';
            if (!confirmationResult || code.length < 6) {
                if (feedback) feedback.textContent = 'Enter the 6-digit OTP code.';
                return;
            }
            verifyBtn.disabled = true;
            try {
                const cred = await confirmationResult.confirm(code);
                const phone = buildFullPhone();
                if (tokenInput) tokenInput.value = await cred.user.getIdToken();
                sessionVerifiedPhones.add(phone);
                setVerifiedUi(true, 'Mobile number verified. You may now submit your application.');
            } catch (_err) {
                if (feedback) feedback.textContent = 'Invalid OTP code. Please try again.';
                verifyBtn.disabled = false;
            }
        });
    }
})();
</script>
@endsection
