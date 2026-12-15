@extends('layouts.admin')
@section('title', 'Roles & Permissions — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Roles & Permissions')

@section('header_actions')
    @if(auth()->user()->hasPermission('roles.create'))
        <a href="{{ route('admin.roles.create') }}" class="px-4 py-2 hrms-accent-bg text-white text-xs font-medium rounded-md hover:opacity-95 whitespace-nowrap">
            Create Role
        </a>
    @endif
@endsection

@section('content')
<div class="mb-6">
    <h1 class="font-display text-2xl font-bold text-slate-900">Roles &amp; Permissions</h1>
    <p class="text-sm text-slate-500 mt-1">Define role-based access control across jobs, candidate workflows, and system settings.</p>
</div>

<div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
    <table class="w-full text-sm text-left">
        <thead class="bg-slate-50 text-xs text-slate-500 border-b border-slate-200">
            <tr>
                <th class="px-6 py-3 font-medium">Role</th>
                <th class="px-4 py-3 font-medium">Description</th>
                <th class="px-4 py-3 font-medium text-right">Permissions</th>
                <th class="px-4 py-3 font-medium text-right">Staff Assigned</th>
                <th class="px-6 py-3 font-medium text-right">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-200">
            @foreach($roles as $role)
                <tr class="hover:bg-slate-50">
                    <td class="px-6 py-4">
                        <div class="font-medium text-slate-900">{{ $role->name }}</div>
                        <div class="font-mono text-xs text-slate-500">{{ $role->slug }} @if($role->is_system) · System @endif</div>
                    </td>
                    <td class="px-4 py-4 text-slate-600 max-w-md">{{ $role->description }}</td>
                    <td class="px-4 py-4 text-right font-mono text-slate-900">{{ $role->permissions_count }}</td>
                    <td class="px-4 py-4 text-right font-mono text-slate-900">{{ $role->users_count }}</td>
                    <td class="px-6 py-4 text-right whitespace-nowrap space-x-3">
                        <a href="{{ route('admin.roles.edit', $role) }}" class="text-xs font-medium text-blue-700 hover:underline">Edit Permissions</a>
                        @if(!$role->is_system)
                            <form method="POST" action="{{ route('admin.roles.destroy', $role) }}" class="inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-xs font-medium text-red-700 hover:underline">Delete</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@endsection
