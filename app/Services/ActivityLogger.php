<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;

class ActivityLogger
{
    public static function log(User $user, string $activity, string $description, ?string $ipAddress = null): ActivityLog
    {
        $resolvedIp = $ipAddress ?? (app()->bound('request') ? request()->ip() : null);

        return ActivityLog::create([
            'user_id' => $user->id,
            'activity' => $activity,
            'description' => $description,
            'ip_address' => $resolvedIp,
        ]);
    }
}
