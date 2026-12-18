<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CrmActivity extends Model
{
    protected $table = 'crm_activities';

    protected $fillable = [
        'module_key',
        'record_id',
        'user_id',
        'type',
        'description',
        'activity_at',
    ];

    protected function casts(): array
    {
        return [
            'activity_at' => 'datetime',
        ];
    }

    /**
     * Activity belongs to a user.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Activity belongs to a CRM record.
     */
    public function record(): BelongsTo
    {
        return $this->belongsTo(CrmRecord::class, 'record_id');
    }
}
