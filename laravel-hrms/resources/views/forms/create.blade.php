@extends('layouts.admin')

@section('title', 'Create Form — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Forms / Create')

@section('content')
<div class="max-w-2xl space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Create New Form</h1>
            <p class="text-sm text-slate-500 mt-1">Once created, configure Form Fields, Confirmations, Notifications, and Multi-Step Workflows.</p>
        </div>
        <a href="{{ route('admin.forms.index') }}" class="text-xs font-medium text-slate-600 hover:text-slate-900">&larr; Back to Forms</a>
    </div>

    <form method="POST" action="{{ route('admin.forms.store') }}" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
        @csrf
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Form Name <span class="text-red-500">*</span></label>
            <input type="text" name="name" value="{{ old('name') }}" required placeholder="e.g. Offer Approval Request Form" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Category</label>
                <select name="category" class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
                    <option value="recruitment">Recruitment</option>
                    <option value="onboarding">Onboarding</option>
                    <option value="hr_request">HR Request</option>
                    <option value="custom" selected>Custom Form</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
                    <option value="active" selected>Active (Accepting Submissions)</option>
                    <option value="inactive">Inactive (Draft)</option>
                </select>
            </div>
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Description</label>
            <textarea name="description" rows="3" placeholder="Explain the purpose of this form and its post-submission workflow..." class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">{{ old('description') }}</textarea>
        </div>
        <div class="flex justify-end gap-3 pt-4 border-t border-slate-200">
            <a href="{{ route('admin.forms.index') }}" class="px-4 py-2 text-sm text-slate-600 hover:text-slate-900">Cancel</a>
            <button type="submit" class="px-5 py-2 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95">Create &amp; Configure Form</button>
        </div>
    </form>
</div>
@endsection
