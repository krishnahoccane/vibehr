<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkflowActivityLog extends Model
{
    protected $fillable = [
        'form_entry_id',
        'step_id',
        'step_name',
        'step_type',
        'event_type',
        'actor_user_id',
        'actor_name',
        'status',
        'notes',
        'meta_json',
    ];

    protected function casts(): array
    {
        return [
            'meta_json' => 'array',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(FormEntry::class, 'form_entry_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
