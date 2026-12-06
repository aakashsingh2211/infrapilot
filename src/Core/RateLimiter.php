<?php

declare(strict_types=1);

namespace InfraPilot\Core;

/** Fixed-window rate limiter backed by the database (works across PHP workers). */
final class RateLimiter
{
    /** Register a hit; returns true if the request is allowed. */
    public static function hit(string $bucket, int $max, int $windowSeconds): bool
    {
        $bucket = substr(hash('sha256', $bucket), 0, 64);
        $now = time();
        $row = Database::one('SELECT hits, window_start FROM rate_limits WHERE bucket = ?', [$bucket]);
        if ($row === null || $now - (int) $row['window_start'] >= $windowSeconds) {
            Database::run(
                'INSERT INTO rate_limits (bucket, hits, window_start) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE hits = 1, window_start = VALUES(window_start)',
                [$bucket, $now]
            );
            return true;
        }
        Database::run('UPDATE rate_limits SET hits = hits + 1 WHERE bucket = ?', [$bucket]);
        return ((int) $row['hits'] + 1) <= $max;
    }

    /** Like hit(), but falls back to a per-session counter when the DB is not available yet (installer). */
    public static function hitSafe(string $bucket, int $max, int $windowSeconds): bool
    {
        try {
            return self::hit($bucket, $max, $windowSeconds);
        } catch (\Throwable) {
            $now = time();
            $s = $_SESSION['_rl'][$bucket] ?? ['hits' => 0, 'start' => $now];
            if ($now - $s['start'] >= $windowSeconds) {
                $s = ['hits' => 0, 'start' => $now];
            }
            $s['hits']++;
            $_SESSION['_rl'][$bucket] = $s;
            return $s['hits'] <= $max;
        }
    }

    public static function tooMany(string $bucket, int $max, int $windowSeconds): bool
    {
        $bucket = substr(hash('sha256', $bucket), 0, 64);
        $row = Database::one('SELECT hits, window_start FROM rate_limits WHERE bucket = ?', [$bucket]);
        return $row !== null && time() - (int) $row['window_start'] < $windowSeconds && (int) $row['hits'] >= $max;
    }

    public static function clear(string $bucket): void
    {
        Database::run('DELETE FROM rate_limits WHERE bucket = ?', [substr(hash('sha256', $bucket), 0, 64)]);
    }

    public static function purge(): void
    {
        Database::run('DELETE FROM rate_limits WHERE window_start < ?', [time() - 86400]);
    }
}
