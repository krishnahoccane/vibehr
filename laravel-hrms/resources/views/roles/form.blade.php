@extends('layouts.admin')
@section('title', ($role->exists ? 'Edit Role' : 'Create Role') . ' — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Roles / ' . ($role->exists ? $role->name : 'New Role'))

@section('content')
<div class="max-w-4xl">
    <h1 class="font-display text-2xl font-bold text-slate-900 mb-6">{{ $role->exists ? "Edit Role: {$role->name}" : 'Create New Role' }}</h1>

    <form method="POST" action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}" class="bg-white border border-slate-200 rounded-lg p-6 space-y-6">
        @csrf
        @if($role->exists) @method('PUT') @endif

        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Role Name</label>
                <input type="text" name="name" value="{{ old('name', $role->name) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Description</label>
                <input type="text" name="description" value="{{ old('description', $role->description) }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
            </div>
        </div>

        @php $assignedIds = old('permissions', $role->exists ? $role->permissions->pluck('id')->toArray() : []); @endphp

        <div class="border-t border-slate-200 pt-6">
            <h2 class="font-display text-base font-semibold text-slate-900 mb-4">Permission Matrix</h2>
            <div class="space-y-5">
                @foreach($groupedPermissions as $module => $perms)
                    <div class="border border-slate-200 rounded-md p-4">
                        <div class="text-xs font-semibold text-slate-800 capitalize mb-3">{{ $module }} Module</div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            @foreach($perms as $perm)
                                <label class="flex items-start gap-2.5 text-sm">
                                    <input type="checkbox" name="permissions[]" value="{{ $perm->id }}"
                                        {{ in_array($perm->id, $assignedIds) ? 'checked' : '' }}
                                        class="mt-0.5 rounded border-slate-300 text-blue-700">
                                    <span>
                                        <span class="font-medium text-slate-800 block leading-tight">{{ $perm->name }}</span>
                                        <span class="text-xs text-slate-500">{{ $perm->description }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200">
            <a href="{{ route('admin.roles.index') }}" class="px-4 py-2 text-sm text-slate-600 hover:text-slate-900">Cancel</a>
            <button type="submit" class="px-5 py-2 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">
                Save Role &amp; Permissions
            </button>
        </div>
    </form>
</div>
@endsection
