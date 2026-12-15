<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationStatusHistory extends Model
{
    protected $fillable = [
        'job_application_id',
        'from_status',
        'to_status',
        'notes',
        'visible_to_candidate',
        'changed_by',
    ];

    protected function casts(): array
    {
        return [
            'visible_to_candidate' => 'boolean',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
