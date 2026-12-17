@extends('layouts.public')

@section('title', $form->name . ' — ' . $branding['company_name'])

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div class="flex items-center justify-between gap-4">
        <div>
            <div class="text-xs font-mono uppercase tracking-wider text-slate-500">{{ str_replace('_', ' ', $form->category) }} form</div>
            <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900 mt-1">{{ $form->name }}</h1>
            @if($form->description)
                <p class="text-sm text-slate-600 mt-1">{{ $form->description }}</p>
            @endif
        </div>
        @auth
            <a href="{{ route('admin.workflows.submit') }}" class="text-xs font-medium text-blue-700 hover:underline whitespace-nowrap">&larr; All Forms</a>
        @endauth
    </div>

    @if($parentEntry)
        <div class="p-4 rounded-lg border border-violet-200 bg-violet-50 text-violet-900 text-xs space-y-1">
            <div class="font-semibold">Connected Workflow Step — Parent Entry {{ $parentEntry->entry_code }}</div>
            <p>Submitting this form will automatically resume <strong>{{ $parentEntry->form->name ?? 'Parent Workflow' }}</strong>.</p>
        </div>
    @endif

    @if($errors->any())
        <div class="p-4 border border-red-200 bg-red-50 text-red-800 text-sm rounded-md">
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('forms.public.submit', $form) }}" enctype="multipart/form-data" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
        @csrf
        @if($parentEntry)
            <input type="hidden" name="parent_entry_code" value="{{ $parentEntry->entry_code }}">
        @endif

        <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
            @foreach($form->fields() as $field)
                @php
                    $key = $field['key'];
                    $val = old('fields.' . $key, $prefill[$key] ?? ($field['default_value'] ?? ''));
                    $req = !empty($field['required']);
                    $isHidden = !empty($field['hidden']);
                    $colClass = \App\Services\FormWorkflowEngine::fieldWidthColClass($field);
                @endphp
                @if($isHidden)
                    @if(($field['type'] ?? 'text') !== 'file')
                        <input type="hidden" name="fields[{{ $key }}]" value="{{ $val }}">
                    @endif
                @else
                    <div class="{{ $colClass }}">
                        <label class="block text-xs font-medium text-slate-700 mb-1">
                            {{ $field['label'] }}
                            @if($req) <span class="text-red-500">*</span> @else <span class="text-slate-400 font-normal">(Optional)</span> @endif
                        </label>

                        @if(($field['type'] ?? 'text') === 'textarea')
                            <textarea name="fields[{{ $key }}]" rows="3" {{ $req ? 'required' : '' }} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">{{ $val }}</textarea>
                        @elseif(($field['type'] ?? 'text') === 'select')
                            <select name="fields[{{ $key }}]" {{ $req ? 'required' : '' }} class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
                                <option value="">-- Select --</option>
                                @foreach(array_filter(array_map('trim', explode(',', (string) ($field['options'] ?? '')))) as $opt)
                                    <option value="{{ $opt }}" {{ $val === $opt ? 'selected' : '' }}>{{ $opt }}</option>
                                @endforeach
                            </select>
                        @elseif(($field['type'] ?? 'text') === 'checkbox')
                            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                                <input type="checkbox" name="fields[{{ $key }}]" value="Yes" {{ $val === 'Yes' ? 'checked' : '' }} {{ $req ? 'required' : '' }} class="rounded border-slate-300">
                                <span>Confirm {{ $field['label'] }}</span>
                            </label>
                        @elseif(($field['type'] ?? 'text') === 'file')
                            @php
                                $allowedExts = \App\Services\FormWorkflowEngine::allowedFileExtensionsForField($field);
                                $acceptAttr = '.' . implode(',.', $allowedExts);
                            @endphp
                            <input type="file"
                                   name="fields[{{ $key }}]"
                                   accept="{{ $acceptAttr }}"
                                   {{ $req ? 'required' : '' }}
                                   class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-md file:border file:border-slate-300 file:bg-white file:text-slate-700 hover:file:bg-slate-50">
                            <p class="text-[11px] text-slate-500 mt-1">Accepted: {{ strtoupper(implode(', ', $allowedExts)) }} (max 10 MB)</p>
                        @else
                            <input type="{{ in_array($field['type'] ?? 'text', ['email', 'number', 'date', 'url'], true) ? $field['type'] : 'text' }}"
                                   name="fields[{{ $key }}]"
                                   value="{{ $val }}"
                                   {{ $req ? 'required' : '' }}
                                   class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                        @endif
                    </div>
                @endif
            @endforeach
        </div>

        <div class="pt-4 border-t border-slate-200 flex justify-end">
            <button type="submit" class="px-5 py-2.5 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95">
                {{ $form->submissionSettings()['submit_button_label'] ?? 'Submit Form' }}
            </button>
        </div>
    </form>
</div>
@endsection
