<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Moves objects that landed under a stray key prefix back to their real key.
 *
 * Between the deploys of a40dca0 and 255e59f (2026-10-21) the `spaces` disk
 * carried a `root` on the s3 driver, so every upload was written under
 * `/workspace/storage/app/public/spaces/<path>` while the URLs in the database
 * point at `<path>`. This copies each such object to `<path>` (keeping the
 * public-read ACL) and, with --delete, removes the stray copy. Idempotent:
 * an object already present at the target is skipped.
 *
 *   php artisan spaces:unprefix --dry-run
 *   php artisan spaces:unprefix
 *   php artisan spaces:unprefix --delete
 */
final class SpacesUnprefix extends Command
{
    protected $signature = 'spaces:unprefix
        {--prefix=/workspace/storage/app/public/spaces/ : Stray key prefix to strip}
        {--dry-run : List what would move, change nothing}
        {--delete : Remove the stray copy after a successful copy}';

    protected $description = 'Move Spaces objects written under a stray key prefix back to their real key';

    public function handle(): int
    {
        $disk = Storage::disk('spaces');
        if (config('filesystems.disks.spaces.driver') !== 's3') {
            $this->error('The spaces disk is not on the s3 driver; nothing to do.');

            return self::FAILURE;
        }

        /** @var \Aws\S3\S3Client $client */
        $client = $disk->getClient();
        $bucket = (string) config('filesystems.disks.spaces.bucket');
        $prefix = (string) $this->option('prefix');
        $dryRun = (bool) $this->option('dry-run');

        $moved = $skipped = $failed = 0;
        $token = null;

        do {
            $page = $client->listObjectsV2(array_filter([
                'Bucket' => $bucket,
                'Prefix' => $prefix,
                'ContinuationToken' => $token,
            ]));

            foreach ($page['Contents'] ?? [] as $object) {
                $key = $object['Key'];
                $target = substr($key, strlen($prefix));
                if ($target === '' || $target === false) {
                    continue;
                }

                if ($client->doesObjectExistV2($bucket, $target)) {
                    $this->line("skip   {$target} (already at target)");
                    $skipped++;

                    continue;
                }

                $this->line(($dryRun ? 'would move ' : 'move   ')."{$target} ({$object['Size']} bytes)");
                if ($dryRun) {
                    $moved++;

                    continue;
                }

                try {
                    $client->copyObject([
                        'Bucket' => $bucket,
                        'Key' => $target,
                        'CopySource' => $bucket.'/'.$key,
                        'ACL' => 'public-read',
                        'MetadataDirective' => 'COPY',
                    ]);
                    if ($this->option('delete')) {
                        $client->deleteObject(['Bucket' => $bucket, 'Key' => $key]);
                    }
                    $moved++;
                } catch (\Throwable $e) {
                    $this->error("failed {$target}: {$e->getMessage()}");
                    $failed++;
                }
            }

            $token = $page['NextContinuationToken'] ?? null;
        } while ($page['IsTruncated'] ?? false);

        $this->info(($dryRun ? 'Dry run. ' : '')."moved={$moved} skipped={$skipped} failed={$failed}");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
