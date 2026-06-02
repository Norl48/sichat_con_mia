<?php

namespace App\Models\Microsip;

use Illuminate\Database\Eloquent\Model;

class MicrosipSyncLog extends Model
{
    protected $table = 'microsip_sync_log';

    protected $fillable = [
        'entity',
        'mode',
        'started_at',
        'finished_at',
        'status',
        'records_processed',
        'records_created',
        'records_updated',
        'records_deleted',
        'error_message',
        'cursor',
    ];

    protected $casts = [
        'cursor' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'records_processed' => 'integer',
        'records_created' => 'integer',
        'records_updated' => 'integer',
        'records_deleted' => 'integer',
    ];

    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    public const MODE_FULL = 'full';
    public const MODE_INCREMENTAL = 'incremental';
}
