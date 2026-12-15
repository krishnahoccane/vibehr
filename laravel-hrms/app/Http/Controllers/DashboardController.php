<?php

namespace App\Http\Controllers;

use App\Enums\ApplicationStatus;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\Role;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $metrics = [
            'active_jobs' => JobPosting::where('status', 'active')->count(),
            'inactive_jobs' => JobPosting::where('status', 'inactive')->count(),
            'total_applications' => JobApplication::count(),
            'interviews_scheduled' => JobApplication::where('status', ApplicationStatus::INTERVIEW_SCHEDULED->value)->count(),
            'offers_extended' => JobApplication::where('status', ApplicationStatus::OFFER_EXTENDED->value)->count(),
            'hired_count' => JobApplication::where('status', ApplicationStatus::HIRED->value)->count(),
            'roles_count' => Role::count(),
        ];

        $stageCounts = [];
        foreach (ApplicationStatus::pipelineStages() as $stage) {
            $stageCounts[] = [
                'status' => $stage,
                'label' => $stage->label(),
                'count' => JobApplication::where('status', $stage->value)->count(),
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
