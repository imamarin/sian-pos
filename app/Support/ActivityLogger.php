<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class ActivityLogger
{
    private static ?bool $tableExistsCache = null;

    public static bool $suspended = false;

    public static function withoutLogging(callable $callback): mixed
    {
        $prev = self::$suspended;
        self::$suspended = true;
        try {
            return $callback();
        } finally {
            self::$suspended = $prev;
        }
    }

    public static function resetTableCache(): void
    {
        self::$tableExistsCache = null;
    }

    public static function log(
        string $module,
        string $action,
        string $description,
        ?Model $subject = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $branchId = null,
        ?User $actor = null
    ): ?ActivityLog {
        if (self::$suspended) {
            return null;
        }

        // Skip automatic logging during artisan seed/migrate (keep enabled in HTTP requests & PHPUnit tests)
        if (app()->runningInConsole() && !app()->runningUnitTests()) {
            return null;
        }

        if (!self::isTableAvailable()) {
            return null;
        }

        try {
            $user = $actor ?? Auth::user();
            $resolvedBranchId = $branchId;

            if ($resolvedBranchId === null && $subject && isset($subject->branch_id) && $subject->branch_id) {
                $resolvedBranchId = (int) $subject->branch_id;
            }
            if ($resolvedBranchId === null) {
                $resolvedBranchId = BranchContext::currentBranchId($user);
            }

            $request = app()->bound('request') ? request() : null;
            $ip = $request ? $request->ip() : null;
            $ua = $request ? substr((string) $request->userAgent(), 0, 500) : null;

            return ActivityLog::create([
                'user_id' => $user?->id,
                'user_name' => $user?->name ?? ($actor?->name ?? 'Sistem'),
                'branch_id' => $resolvedBranchId,
                'module' => $module,
                'action' => $action,
                'description' => mb_substr($description, 0, 500),
                'subject_type' => $subject ? get_class($subject) : null,
                'subject_id' => $subject?->getKey(),
                'old_values' => !empty($oldValues) ? self::sanitizeValues($oldValues) : null,
                'new_values' => !empty($newValues) ? self::sanitizeValues($newValues) : null,
                'ip_address' => $ip,
                'user_agent' => $ua ?: null,
            ]);
        } catch (\Throwable $e) {
            // Never break operational flows due to audit logging
            return null;
        }
    }

    private static function isTableAvailable(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('activity_logs');
        }

        if (self::$tableExistsCache === null) {
            self::$tableExistsCache = Schema::hasTable('activity_logs');
        }

        return self::$tableExistsCache;
    }

    private static function sanitizeValues(array $values): array
    {
        $blocked = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];
        $clean = [];

        foreach ($values as $key => $val) {
            if (in_array(strtolower((string) $key), $blocked, true)) {
                continue;
            }
            $clean[$key] = $val;
        }

        return $clean;
    }
}

