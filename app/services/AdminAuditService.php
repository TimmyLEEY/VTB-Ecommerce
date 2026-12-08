<?php

namespace App\Services;

use App\Models\AdminActivityLog;
use App\Models\User;
use Illuminate\Support\Str;

class AdminAuditService
{
    public function record(
        User $actor,
        string $action,
        string $description,
        array $metadata = []
    ): AdminActivityLog {

        $log = new AdminActivityLog();

        $log->forceFill([
            'actor_id' => $actor->id,
            'target_user_id' => null,
            'action' => Str::limit($action, 100, ''),
            'description' => Str::limit(
                $description,
                500,
                ''
            ),
            'metadata' => $metadata,
            'ip_address' => request()->ip(),
            'created_at' => now(),
        ]);

        $log->saveOrFail();

        return $log;
    }
}