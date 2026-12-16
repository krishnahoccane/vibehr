<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Models\JobPosting;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

class WorkflowService
{
    private static bool $schemaChecked = false;

    /**
     * Ensures existing installations pulled via Git automatically have the workflow columns
     * and VARCHAR status column without requiring manual CLI migrations.
     */
    public static function ensureSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;

        try {
            if (Schema::hasTable('job_postings')) {
                if (! Schema::hasColumn('job_postings', 'use_default_workflow')) {
                    Schema::table('job_postings', function ($table) {
                        $table->boolean('use_default_workflow')->default(true);
                    });
                }
                if (! Schema::hasColumn('job_postings', 'custom_workflow')) {
                    Schema::table('job_postings', function ($table) {
                        $table->json('custom_workflow')->nullable();
                    });
                }
                if (! Schema::hasColumn('job_postings', 'application_form_id')) {
                    Schema::table('job_postings', function ($table) {
                        $table->unsignedBigInteger('application_form_id')->nullable()->index();
                    });
                }
            }

            if (Schema::hasTable('job_applications')) {
                $driver = DB::getDriverName();
                if ($driver === 'mysql' || $driver === 'mariadb') {
                    $col = DB::selectOne(
                        "SELECT DATA_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'job_applications' AND COLUMN_NAME = 'status'"
                    );
                    if ($col && strtolower((string) $col->DATA_TYPE) === 'enum') {
                        DB::statement("ALTER TABLE `job_applications` MODIFY `status` VARCHAR(64) NOT NULL DEFAULT 'applied'");
                    }
                }
            }
        } catch (Throwable) {
            // Ignore during pre-install before database connection is established.
        }
    }

    /**
     * Built-in fallback workflow stages used before Settings > Application Workflow is customized.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function systemDefaultStages(): array
    {
        return [
            [
                'key' => 'applied',
                'label' => 'Applied',
                'description' => 'Application received and queued for initial recruiter review.',
                'type' => 'pipeline',
                'is_terminal' => false,
                'is_negative' => false,
                'requires_interview' => false,
                'requires_offer_approval' => false,
            ],
            [
                'key' => 'screening',
                'label' => 'HR Screening',
                'description' => 'Recruiter is evaluating qualifications and role fit.',
                'type' => 'pipeline',
                'is_terminal' => false,
                'is_negative' => false,
                'requires_interview' => false,
                'requires_offer_approval' => false,
            ],
            [
                'key' => 'interview_scheduled',
                'label' => 'Interview Scheduled',
                'description' => 'Initial hiring interview has been scheduled with the panel.',
                'type' => 'pipeline',
                'is_terminal' => false,
                'is_negative' => false,
                'requires_interview' => true,
                'requires_offer_approval' => false,
            ],
            [
                'key' => 'technical_round',
                'label' => 'Technical Assessment',
                'description' => 'Candidate is completing technical or functional domain assessment.',
                'type' => 'pipeline',
                'is_terminal' => false,
                'is_negative' => false,
                'requires_interview' => false,
                'requires_offer_approval' => false,
            ],
            [
                'key' => 'offer_extended',
                'label' => 'Offer Extended',
                'description' => 'Formal compensation and employment offer has been issued.',
                'type' => 'pipeline',
                'is_terminal' => false,
                'is_negative' => false,
                'requires_interview' => false,
                'requires_offer_approval' => true,
            ],
            [
                'key' => 'hired',
                'label' => 'Hired',
                'description' => 'Offer accepted and candidate onboarded.',
                'type' => 'hired',
                'is_terminal' => true,
                'is_negative' => false,
                'requires_interview' => false,
                'requires_offer_approval' => true,
            ],
            [
                'key' => 'rejected',
                'label' => 'Rejected',
                'description' => 'Application did not advance to the next stage.',
                'type' => 'exit',
                'is_terminal' => true,
                'is_negative' => true,
                'requires_interview' => false,
                'requires_offer_approval' => false,
            ],
            [
                'key' => 'withdrawn',
                'label' => 'Withdrawn',
                'description' => 'Candidate withdrew from the hiring process.',
                'type' => 'exit',
                'is_terminal' => true,
                'is_negative' => true,
                'requires_interview' => false,
                'requires_offer_approval' => false,
            ],
        ];
    }

    /**
     * Returns the company's Default Application Workflow stored in Settings (falling back to system defaults).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function defaultWorkflow(): array
    {
        try {
            $raw = Setting::getValue('default_application_workflow');
            if ($raw) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && count($decoded) >= 2) {
                    return self::normalizeStages($decoded);
                }
            }
        } catch (Throwable) {
            // Fallback gracefully when settings table isn't ready yet.
        }

        return self::systemDefaultStages();
    }

    /**
     * Saves the company's Default Application Workflow into the settings table.
     *
     * @param  array<int, array<string, mixed>>  $stages
     * @return array<int, array<string, mixed>>
     */
    public static function saveDefaultWorkflow(array $stages): array
    {
        $normalized = self::validateAndNormalizeStages($stages);
        Setting::setValue('workflow', 'default_application_workflow', json_encode($normalized, JSON_UNESCAPED_UNICODE));

        return $normalized;
    }

    /**
     * Resolves the active workflow for a specific JobPosting (custom if enabled, otherwise default).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forJob(?JobPosting $job): array
    {
        self::ensureSchema();

        if ($job && ! $job->use_default_workflow && is_array($job->custom_workflow) && count($job->custom_workflow) >= 2) {
            return self::normalizeStages($job->custom_workflow);
        }

        return self::defaultWorkflow();
    }

    /**
     * Validates and normalizes submitted workflow stages from Settings or Job Create/Edit forms.
     *
     * @param  array<int, array<string, mixed>>  $rawStages
     * @return array<int, array<string, mixed>>
     */
    public static function validateAndNormalizeStages(array $rawStages): array
    {
        $normalized = self::normalizeStages($rawStages);

        $pipelineStages = array_values(array_filter($normalized, fn (array $s) => ! $s['is_negative']));
        if (count($pipelineStages) < 2) {
            throw new InvalidArgumentException('A workflow must contain at least 2 active pipeline stages (for example, Applied and Hired).');
        }

        return $normalized;
    }

    /**
     * Normalizes raw stage payloads into a consistent schema with unique snake_case keys.
     *
     * @param  array<int, array<string, mixed>>  $rawStages
     * @return array<int, array<string, mixed>>
     */
    public static function normalizeStages(array $rawStages): array
    {
        $result = [];
        $usedKeys = [];

        foreach ($rawStages as $stage) {
            if (! is_array($stage)) {
                continue;
            }

            $label = trim((string) ($stage['label'] ?? ''));
            if ($label === '') {
                continue;
            }

            $rawKey = trim((string) ($stage['key'] ?? ''));
            $baseKey = Str::of($rawKey !== '' ? $rawKey : $label)
                ->lower()
                ->replaceMatches('/[^a-z0-9]+/', '_')
                ->trim('_')
                ->limit(48, '')
                ->toString();

            if ($baseKey === '') {
                $baseKey = 'stage_' . (count($result) + 1);
            }

            $key = $baseKey;
            $suffix = 2;
            while (in_array($key, $usedKeys, true)) {
                $key = $baseKey . '_' . $suffix;
                $suffix++;
            }
            $usedKeys[] = $key;

            $type = (string) ($stage['type'] ?? '');
            if (! in_array($type, ['pipeline', 'hired', 'exit'], true)) {
                $isNeg = filter_var($stage['is_negative'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $isTerm = filter_var($stage['is_terminal'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $type = $isNeg ? 'exit' : ($isTerm ? 'hired' : 'pipeline');
            }

            $isNegative = $type === 'exit';
            $isTerminal = $type === 'hired' || $type === 'exit';

            $result[] = [
                'key' => $key,
                'label' => Str::limit($label, 80, ''),
                'description' => Str::limit(trim((string) ($stage['description'] ?? '')), 260, ''),
                'type' => $type,
                'is_terminal' => $isTerminal,
                'is_negative' => $isNegative,
                'requires_interview' => filter_var($stage['requires_interview'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'requires_offer_approval' => filter_var($stage['requires_offer_approval'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        // Ensure at least the final non-negative stage is marked terminal if none was marked hired
        $pipelineIndices = [];
        $hasPositiveTerminal = false;
        foreach ($result as $idx => $stage) {
            if (! $stage['is_negative']) {
                $pipelineIndices[] = $idx;
                if ($stage['is_terminal']) {
                    $hasPositiveTerminal = true;
                }
            }
        }
        if (! $hasPositiveTerminal && count($pipelineIndices) >= 2) {
            $lastIdx = end($pipelineIndices);
            $result[$lastIdx]['type'] = 'hired';
            $result[$lastIdx]['is_terminal'] = true;
        }

        return $result;
    }

    /**
     * Ordered non-negative pipeline stages shown in the visual progress stepper.
     *
     * @param  array<int, array<string, mixed>>  $stages
     * @return array<int, array<string, mixed>>
     */
    public static function pipelineStages(array $stages): array
    {
        return array_values(array_filter($stages, fn (array $s) => ! ($s['is_negative'] ?? false)));
    }

    /**
     * Exit / negative terminal stages (e.g. Rejected, Withdrawn) reachable from active stages.
     *
     * @param  array<int, array<string, mixed>>  $stages
     * @return array<int, array<string, mixed>>
     */
    public static function exitStages(array $stages): array
    {
        return array_values(array_filter($stages, fn (array $s) => (bool) ($s['is_negative'] ?? false)));
    }

    /**
     * Initial stage for newly submitted applications on a workflow.
     *
     * @param  array<int, array<string, mixed>>  $stages
     * @return array<string, mixed>
     */
    public static function initialStage(array $stages): array
    {
        $pipeline = self::pipelineStages($stages);
        if (count($pipeline) > 0) {
            return $pipeline[0];
        }

        return $stages[0] ?? self::systemDefaultStages()[0];
    }

    /**
     * Finds a stage definition by key within the given workflow, or falls back safely.
     *
     * @param  array<int, array<string, mixed>>  $stages
     * @return array<string, mixed>
     */
    public static function findStage(array $stages, string $statusKey): array
    {
        foreach ($stages as $stage) {
            if (($stage['key'] ?? '') === $statusKey) {
                return $stage;
            }
        }

        foreach (self::defaultWorkflow() as $stage) {
            if (($stage['key'] ?? '') === $statusKey) {
                return $stage;
            }
        }

        $enum = ApplicationStatus::tryFrom($statusKey);
        if ($enum) {
            return [
                'key' => $enum->value,
                'label' => $enum->label(),
                'description' => $enum->description(),
                'type' => in_array($enum, [ApplicationStatus::REJECTED, ApplicationStatus::WITHDRAWN], true)
                    ? 'exit'
                    : ($enum === ApplicationStatus::HIRED ? 'hired' : 'pipeline'),
                'is_terminal' => in_array($enum, [ApplicationStatus::HIRED, ApplicationStatus::REJECTED, ApplicationStatus::WITHDRAWN], true),
                'is_negative' => in_array($enum, [ApplicationStatus::REJECTED, ApplicationStatus::WITHDRAWN], true),
                'requires_interview' => $enum === ApplicationStatus::INTERVIEW_SCHEDULED,
                'requires_offer_approval' => in_array($enum, [ApplicationStatus::OFFER_EXTENDED, ApplicationStatus::HIRED], true),
            ];
        }

        return [
            'key' => $statusKey,
            'label' => Str::headline($statusKey),
            'description' => 'Workflow stage updated.',
            'type' => 'pipeline',
            'is_terminal' => false,
            'is_negative' => false,
            'requires_interview' => false,
            'requires_offer_approval' => false,
        ];
    }

    /**
     * Returns the index of $statusKey in the ordered pipeline stages (-1 for exit/negative stages).
     *
     * @param  array<int, array<string, mixed>>  $stages
     */
    public static function stepIndex(array $stages, string $statusKey): int
    {
        foreach (self::pipelineStages($stages) as $index => $stage) {
            if (($stage['key'] ?? '') === $statusKey) {
                return $index;
            }
        }

        return -1;
    }

    /**
     * Computes valid next transitions from $currentKey within $stages.
     *
     * @param  array<int, array<string, mixed>>  $stages
     * @return array<int, array<string, mixed>>
     */
    public static function allowedTransitions(array $stages, string $currentKey): array
    {
        $current = self::findStage($stages, $currentKey);
        if (! empty($current['is_terminal'])) {
            return [];
        }

        $pipeline = self::pipelineStages($stages);
        $exits = self::exitStages($stages);
        $currentIdx = self::stepIndex($stages, $currentKey);

        $next = [];
        if ($currentIdx === -1) {
            // Current status was removed from an edited workflow — allow moving to any stage in the active workflow
            foreach ($pipeline as $stage) {
                if ($stage['key'] !== $currentKey) {
                    $next[] = $stage;
                }
            }
        } else {
            if (isset($pipeline[$currentIdx + 1])) {
                $next[] = $pipeline[$currentIdx + 1];
            }
            // Also allow advancing directly to a final 'hired' stage only when immediately preceding it,
            // or skipping intermediate optional stages only if explicitly desired — keep strict sequential progression
            // plus all exit stages so the workflow order is faithfully enforced.
        }

        foreach ($exits as $exitStage) {
            if ($exitStage['key'] !== $currentKey) {
                $next[] = $exitStage;
            }
        }

        return $next;
    }

    /**
     * Collects all unique stage keys & labels across default workflow and all custom job workflows (for filters).
     *
     * @return array<string, string>
     */
    public static function allDistinctStageOptions(): array
    {
        self::ensureSchema();
        $options = [];

        foreach (self::defaultWorkflow() as $stage) {
            $options[$stage['key']] = $stage['label'];
        }

        try {
            $customJobs = JobPosting::where('use_default_workflow', false)
                ->whereNotNull('custom_workflow')
                ->get(['custom_workflow']);

            foreach ($customJobs as $job) {
                if (is_array($job->custom_workflow)) {
                    foreach (self::normalizeStages($job->custom_workflow) as $stage) {
                        if (! isset($options[$stage['key']])) {
                            $options[$stage['key']] = $stage['label'];
                        }
                    }
                }
            }
        } catch (Throwable) {
            // Ignore if table not migrated yet.
        }

        return $options;
    }
}
