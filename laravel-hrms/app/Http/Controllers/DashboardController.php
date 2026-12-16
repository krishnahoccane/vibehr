<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Role;
use App\Services\WorkflowService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        WorkflowService::ensureSchema();

        $defaultStages = WorkflowService::defaultWorkflow();
        $pipelineStages = WorkflowService::pipelineStages($defaultStages);

        $interviewKeys = array_values(array_map(
            fn (array $s) => $s['key'],
            array_filter($defaultStages, fn (array $s) => ! empty($s['requires_interview']))
        ));
        if (empty($interviewKeys)) {
            $interviewKeys = ['interview_scheduled'];
        }

        $hiredKeys = array_values(array_map(
            fn (array $s) => $s['key'],
            array_filter($defaultStages, fn (array $s) => ($s['type'] ?? '') === 'hired')
        ));
        if (empty($hiredKeys)) {
            $hiredKeys = ['hired'];
        }

        $offerKeys = array_values(array_map(
            fn (array $s) => $s['key'],
            array_filter($defaultStages, fn (array $s) => ! empty($s['requires_offer_approval']) && ($s['type'] ?? '') !== 'hired')
        ));
        if (empty($offerKeys)) {
            $offerKeys = ['offer_extended'];
        }

        $metrics = [
            'active_jobs' => JobPosting::where('status', 'active')->count(),
            'inactive_jobs' => JobPosting::where('status', 'inactive')->count(),
            'total_applications' => JobApplication::count(),
            'interviews_scheduled' => JobApplication::whereIn('status', $interviewKeys)->count(),
            'offers_extended' => JobApplication::whereIn('status', $offerKeys)->count(),
            'hired_count' => JobApplication::whereIn('status', $hiredKeys)->count(),
            'roles_count' => Role::count(),
        ];

        $stageCounts = [];
        foreach ($pipelineStages as $stage) {
            $stageCounts[] = [
                'status' => $stage['key'],
                'label' => $stage['label'],
                'count' => JobApplication::where('status', $stage['key'])->count(),
            ];
        }

        $recentApplications = JobApplication::with('jobPosting')
            ->latest()
            ->limit(8)
            ->get();

        $topJobs = JobPosting::withCount('applications')
            ->orderByDesc('applications_count')
            ->limit(6)
            ->get();

        return view('dashboard.index', compact('metrics', 'stageCounts', 'recentApplications', 'topJobs'));
    }
}
