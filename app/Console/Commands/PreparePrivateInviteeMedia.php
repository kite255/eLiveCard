<?php

namespace App\Console\Commands;

use App\Models\InviteeUpload;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class PreparePrivateInviteeMedia extends Command
{
    protected $signature = 'invitee-media:prepare-private
        {--event= : Restrict to one event ID}
        {--apply : Copy and switch database references; retain original public files}';

    protected $description = 'Inspect legacy guest photos or prepare verified private copies without deleting original files';

    public function handle(): int
    {
        $event = $this->option('event');
        if ($event !== null && (! ctype_digit((string) $event) || (int) $event < 1)) {
            $this->error('Invalid event ID.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $totals = ['eligible' => 0, 'copied' => 0, 'skipped' => 0, 'failed' => 0];
        $query = InviteeUpload::query()->photos()->whereNotNull('file_path')
            ->where('file_path', 'not like', 'invitee-media/%');

        if ($event !== null) {
            $query->where('event_id', (int) $event);
        }

        $query->chunkById(100, function ($rows) use ($apply, $public, $private, &$totals): void {
            foreach ($rows as $row) {
                try {
                    $result = DB::transaction(function () use ($row, $apply, $public, $private): string {
                        $record = InviteeUpload::query()->lockForUpdate()->find($row->id);
                        if (! $record || ! $record->isPhoto() || $record->file_path !== $row->file_path) {
                            return 'skipped';
                        }

                        $source = (string) $record->file_path;
                        $prefix = 'events/'.$record->event_id.'/invitee-uploads/';
                        $filename = substr($source, strlen($prefix));
                        if (! str_starts_with($source, $prefix)
                            || ! preg_match('/\A[A-Za-z0-9_.-]+\.(?:jpe?g|png|webp)\z/i', $filename)
                            || ! $public->exists($source)) {
                            return 'skipped';
                        }

                        $sourceHash = hash_file('sha256', $public->path($source));
                        if ($sourceHash === false) {
                            throw new RuntimeException('Cannot hash original photo.');
                        }

                        $target = 'invitee-media/events/'.$record->event_id.'/legacy-'.$record->id.'-'.$sourceHash.'.'.strtolower(pathinfo($filename, PATHINFO_EXTENSION));
                        if (! $apply) {
                            return 'eligible';
                        }

                        if (! $private->exists($target)) {
                            $stream = $public->readStream($source);
                            if (! is_resource($stream)) {
                                throw new RuntimeException('Cannot read original photo.');
                            }
                            try {
                                if (! $private->writeStream($target, $stream)) {
                                    throw new RuntimeException('Cannot write private copy.');
                                }
                            } finally {
                                fclose($stream);
                            }
                        }

                        $targetHash = hash_file('sha256', $private->path($target));
                        $currentHash = hash_file('sha256', $public->path($source));
                        if ($targetHash === false || $currentHash === false
                            || ! hash_equals($sourceHash, $targetHash) || ! hash_equals($sourceHash, $currentHash)) {
                            throw new RuntimeException('Photo integrity check failed.');
                        }

                        if (! $record->forceFill(['file_path' => $target])->save()) {
                            throw new RuntimeException('Cannot update photo reference.');
                        }

                        // Never delete originals here. Retirement requires a separate
                        // verified inventory, backup and explicit operational approval.
                        return 'copied';
                    });

                    $totals[$result]++;
                } catch (Throwable $exception) {
                    report($exception);
                    $totals['failed']++;
                    $this->error('Photo record '.$row->id.' requires review.');
                }
            }
        });

        foreach ($totals as $key => $count) {
            $this->line($key.': '.$count);
        }
        $this->info($apply
            ? 'Original public files retained. Public URL retirement is still required.'
            : 'Dry run only. No files or database references changed.');

        return $totals['failed'] || $totals['skipped'] ? self::FAILURE : self::SUCCESS;
    }
}
