
<?php

namespace App\Console\Commands;

use App\Events\OutboxMessageReady;
use App\Models\OutboxMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProcessOutbox extends Command
{
    protected $signature = 'outbox:process {--limit=100}';

    protected $description = 'Process pending transactional outbox messages';

    public function handle(): int
    {
        $limit = (int) $this->option('limit');

        if ($limit < 1) {
            $this->error('The limit must be greater than zero.');

            return self::FAILURE;
        }

        $processed = 0;
        $failed = 0;

        while (($processed + $failed) < $limit) {
            $id = OutboxMessage::query()
                ->whereNull('published_at')
                ->orderBy('id')
                ->value('id');

            if ($id === null) {
                break;
            }

            try {
                $published = DB::transaction(function () use ($id) {
                    $message = OutboxMessage::query()
                        ->whereKey($id)
                        ->lockForUpdate()
                        ->first();

                    if (
                        $message === null ||
                        $message->published_at !== null
                    ) {
                        return false;
                    }

                    OutboxMessageReady::dispatch($message);

                    $message->forceFill([
                        'published_at' => now(),
                        'last_error' => null,
                    ])->save();

                    return true;
                });

                if ($published) {
                    $processed++;
                }
            } catch (Throwable $exception) {
                OutboxMessage::query()
                    ->whereKey($id)
                    ->whereNull('published_at')
                    ->increment('attempts');

                OutboxMessage::query()
                    ->whereKey($id)
                    ->whereNull('published_at')
                    ->update([
                        'last_error' => mb_substr(
                            $exception->getMessage(),
                            0,
                            60000
                        ),
                        'updated_at' => now(),
                    ]);

                $failed++;
            }
        }

        $this->info("Published: {$processed}");
        $this->info("Failed: {$failed}");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
