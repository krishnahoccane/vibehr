@extends('layouts.admin')
@section('title', ($job->exists ? 'Edit Job' : 'Create Job') . ' — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Jobs / ' . ($job->exists ? $job->code : 'Create'))

@section('content')
<div class="max-w-3xl">
    <h1 class="font-display text-2xl font-bold text-slate-900 mb-6">{{ $job->exists ? "Edit {$job->title}" : 'Create Job Opening' }}</h1>

    <form method="POST" action="{{ $job->exists ? route('admin.jobs.update', $job) : route('admin.jobs.store') }}" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
        @csrf
        @if($job->exists) @method('PUT') @endif

        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Job Title</label>
            <input type="text" name="title" value="{{ old('title', $job->title) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Department</label>
                <input type="text" name="department" value="{{ old('department', $job->department) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Location</label>
                <input type="text" name="location" value="{{ old('location', $job->location) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
        </div>

        <div class="grid grid-cols-4 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Employment Type</label>
                <select name="employment_type" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
                    @foreach(['full_time' => 'Full Time', 'part_time' => 'Part Time', 'contract' => 'Contract', 'internship' => 'Internship'] as $val => $label)
                        <option value="{{ $val }}" {{ old('employment_type', $job->employment_type) === $val ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Work Mode</label>
                <select name="work_mode" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
                    @foreach(['hybrid' => 'Hybrid', 'onsite' => 'On-site', 'remote' => 'Remote'] as $val => $label)
                        <option value="{{ $val }}" {{ old('work_mode', $job->work_mode) === $val ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Openings</label>
                <input type="number" name="openings" min="1" value="{{ old('openings', $job->openings ?? 1) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm bg-white">
                    <option value="active" {{ old('status', $job->status ?? 'active') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="inactive" {{ old('status', $job->status) === 'inactive' ? 'selected' : '' }}>Inactive</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Salary Range (Optional)</label>
                <input type="text" name="salary_range" value="{{ old('salary_range', $job->salary_range) }}" placeholder="$95,000 - $125,000" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Closing Date (Optional)</label>
                <input type="date" name="closes_at" value="{{ old('closes_at', optional($job->closes_at)->format('Y-m-d')) }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
        </div>

        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Short Summary</label>
            <textarea name="summary" rows="2" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">{{ old('summary', $job->summary) }}</textarea>
        </div>

        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Role Description</label>
            <textarea name="description" rows="4" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">{{ old('description', $job->description) }}</textarea>
        </div>

        <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Key Requirements</label>
            <textarea name="requirements" rows="4" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">{{ old('requirements', $job->requirements) }}</textarea>
        </div>

        <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200">
            <a href="{{ route('admin.jobs.index') }}" class="px-4 py-2 text-sm text-slate-600">Cancel</a>
            <button type="submit" class="px-5 py-2 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">
                {{ $job->exists ? 'Update Job' : 'Publish Job' }}
            </button>
        </div>
    </form>
</div>
@endsection
