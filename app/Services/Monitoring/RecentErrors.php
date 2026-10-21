<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reads the most recent reported exceptions straight from Telescope's
 * table, grouped by exception type and message, for the admin dashboard.
 */
final class RecentErrors
{
    /**
     * @return array{last_24h: int, last_7d: int, groups: list<array{class: string, message: string, count: int, last_seen: string, reference: string|null, url: string}>}|null
     */
    public function summary(int $days = 7, int $limit = 5): ?array
    {
        $connection = $this->connection();

        if ($connection === null) {
            return null;
        }

        $since = now()->subDays($days);
        $rows = $connection->table('telescope_entries')
            ->where('type', 'exception')
            ->where('created_at', '>=', $since)
            ->orderByDesc('created_at')
            ->limit(500)
            ->get(['uuid', 'content', 'created_at']);

        $groups = [];

        foreach ($rows as $row) {
            $content = json_decode((string) $row->content, true) ?: [];
            $class = (string) ($content['class'] ?? 'Exception');
            $message = Str::limit((string) ($content['message'] ?? ''), 160);
            $key = $class.'|'.$message;

            $groups[$key] ??= [
                'class' => class_basename($class),
                'message' => $message,
                'count' => 0,
                'last_seen' => (string) $row->created_at,
                'reference' => $content['context']['reference'] ?? null,
                'url' => url(config('telescope.path', 'telescope').'/exceptions/'.$row->uuid),
            ];
            $groups[$key]['count']++;
        }

        return [
            'last_24h' => $connection->table('telescope_entries')
                ->where('type', 'exception')
                ->where('created_at', '>=', now()->subDay())
                ->count(),
            'last_7d' => $rows->count(),
            'groups' => array_slice(array_values($groups), 0, $limit),
        ];
    }

    private function connection(): ?ConnectionInterface
    {
        try {
            $connection = DB::connection(config('telescope.storage.database.connection'));

            return Schema::connection($connection->getName())->hasTable('telescope_entries') ? $connection : null;
        } catch (Throwable) {
            return null;
        }
    }
}
