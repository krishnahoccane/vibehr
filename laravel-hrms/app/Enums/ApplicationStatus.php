<?php

namespace App\Enums;

enum ApplicationStatus: string
{
    case APPLIED = 'applied';
    case SCREENING = 'screening';
    case INTERVIEW_SCHEDULED = 'interview_scheduled';
    case TECHNICAL_ROUND = 'technical_round';
    case OFFER_EXTENDED = 'offer_extended';
    case HIRED = 'hired';
    case REJECTED = 'rejected';
    case WITHDRAWN = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::APPLIED => 'Applied',
            self::SCREENING => 'HR Screening',
            self::INTERVIEW_SCHEDULED => 'Interview Scheduled',
            self::TECHNICAL_ROUND => 'Technical Assessment',
            self::OFFER_EXTENDED => 'Offer Extended',
            self::HIRED => 'Hired',
            self::REJECTED => 'Rejected',
            self::WITHDRAWN => 'Withdrawn',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::APPLIED => 'Application received and queued for initial recruiter review.',
            self::SCREENING => 'Recruiter is evaluating experience, qualifications, and role fit.',
            self::INTERVIEW_SCHEDULED => 'Initial hiring interview has been scheduled with the panel.',
            self::TECHNICAL_ROUND => 'Candidate is completing technical or functional domain assessment.',
            self::OFFER_EXTENDED => 'Formal compensation and employment offer has been issued.',
            self::HIRED => 'Offer accepted and candidate onboarded.',
            self::REJECTED => 'Application did not advance to the next stage.',
            self::WITHDRAWN => 'Candidate withdrew from the hiring process.',
        };
    }

    /**
     * Defines the enforced workflow state machine transitions.
     *
     * @return array<int, self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::APPLIED => [self::SCREENING, self::REJECTED, self::WITHDRAWN],
            self::SCREENING => [self::INTERVIEW_SCHEDULED, self::REJECTED, self::WITHDRAWN],
            self::INTERVIEW_SCHEDULED => [self::TECHNICAL_ROUND, self::OFFER_EXTENDED, self::REJECTED, self::WITHDRAWN],
            self::TECHNICAL_ROUND => [self::OFFER_EXTENDED, self::REJECTED, self::WITHDRAWN],
            self::OFFER_EXTENDED => [self::HIRED, self::REJECTED, self::WITHDRAWN],
            self::HIRED, self::REJECTED, self::WITHDRAWN => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /**
     * Ordered linear stages for candidate real-time progress stepper.
     *
     * @return array<int, self>
     */
    public static function pipelineStages(): array
    {
        return [
            self::APPLIED,
            self::SCREENING,
            self::INTERVIEW_SCHEDULED,
            self::TECHNICAL_ROUND,
            self::OFFER_EXTENDED,
            self::HIRED,
        ];
    }

    public function stepIndex(): int
    {
        $index = array_search($this, self::pipelineStages(), true);
        return $index === false ? -1 : $index;
    }
}
