<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

class IdempotencyKey extends Model
{
    use Prunable;

    public const PROCESSING = 'processing';

    public const COMPLETED = 'completed';

    protected $fillable = [
        'key',
        'request_hash',
        'status',
        'response_code',
        'response_body',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Expired keys are deleted automatically by `php artisan model:prune`
     * (scheduled daily in routes/console.php).
     */
    public function prunable(): Builder
    {
        return static::where('expires_at', '<=', now());
    }
}
