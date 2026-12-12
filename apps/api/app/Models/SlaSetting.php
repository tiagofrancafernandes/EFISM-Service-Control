<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Business hours of the tenant (single row).
 */
class SlaSetting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'timezone',
        'working_days',
        'start_time',
        'end_time',
        'warning_threshold_percent',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'working_days' => 'array',
            'warning_threshold_percent' => 'integer',
        ];
    }
}
