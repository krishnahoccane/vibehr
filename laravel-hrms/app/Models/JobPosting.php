<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobPosting extends Model
{
    protected $fillable = [
        'code',
        'title',
        'slug',
        'department',
        'location',
        'employment_type',
        'work_mode',
        'salary_range',
        'openings',
        'summary',
        'description',
        'requirements',
        'status',
        'closes_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'closes_at' => 'date',
            'openings' => 'integer',
        ];
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->where(function (Builder $q) {
                $q->whereNull('closes_at')->orWhereDate('closes_at', '>=', now());
            });
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
