<?php

namespace App\Http\Controllers;

use App\Models\JobPosting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class JobController extends Controller
{
    public function index(Request $request): View
    {
        $query = JobPosting::withCount('applications')->latest();

        if ($request->filled('status') && in_array($request->string('status')->toString(), ['active', 'inactive'], true)) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('search')) {
            $term = '%' . trim($request->string('search')->toString()) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', $term)
                  ->orWhere('department', 'like', $term)
                  ->orWhere('code', 'like', $term);
            });
        }

        $jobs = $query->paginate(15)->withQueryString();

        return view('jobs.index', compact('jobs'));
    }

    public function create(): View
    {
        return view('jobs.create', ['job' => new JobPosting()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'department' => ['required', 'string', 'max:100'],
            'location' => ['required', 'string', 'max:120'],
            'employment_type' => ['required', 'in:full_time,part_time,contract,internship'],
            'work_mode' => ['required', 'in:onsite,hybrid,remote'],
            'salary_range' => ['nullable', 'string', 'max:100'],
            'openings' => ['required', 'integer', 'min:1', 'max:200'],
            'summary' => ['required', 'string', 'max:600'],
            'description' => ['required', 'string'],
            'requirements' => ['required', 'string'],
            'status' => ['required', 'in:active,inactive'],
            'closes_at' => ['nullable', 'date'],
        ]);

        $code = 'JOB-' . now()->format('Y') . '-' . str_pad((string) (JobPosting::max('id') + 1), 3, '0', STR_PAD_LEFT);
        $slug = Str::slug($data['title']) . '-' . strtolower(Str::random(5));

        JobPosting::create([
            ...$data,
            'code' => $code,
            'slug' => $slug,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('admin.jobs.index')
            ->with('success', "Job opening '{$data['title']}' published.");
    }

    public function edit(JobPosting $job): View
    {
        return view('jobs.create', compact('job'));
    }

    public function update(Request $request, JobPosting $job): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'department' => ['required', 'string', 'max:100'],
            'location' => ['required', 'string', 'max:120'],
            'employment_type' => ['required', 'in:full_time,part_time,contract,internship'],
            'work_mode' => ['required', 'in:onsite,hybrid,remote'],
            'salary_range' => ['nullable', 'string', 'max:100'],
            'openings' => ['required', 'integer', 'min:1', 'max:200'],
            'summary' => ['required', 'string', 'max:600'],
            'description' => ['required', 'string'],
            'requirements' => ['required', 'string'],
            'status' => ['required', 'in:active,inactive'],
            'closes_at' => ['nullable', 'date'],
        ]);

        $job->update($data);

        return redirect()->route('admin.jobs.index')
            ->with('success', "Job '{$job->title}' updated.");
    }

    public function toggleStatus(JobPosting $job): RedirectResponse
    {
        $nextStatus = $job->status === 'active' ? 'inactive' : 'active';
        $job->update(['status' => $nextStatus]);

        return back()->with('success', "Job '{$job->title}' marked as {$nextStatus}.");
    }

    public function destroy(JobPosting $job): RedirectResponse
    {
        $title = $job->title;
        $job->delete();

        return redirect()->route('admin.jobs.index')
            ->with('success', "Job '{$title}' deleted.");
    }
}
