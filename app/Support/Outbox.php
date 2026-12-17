
<?php

namespace App\Support;

use App\Models\OutboxMessage;
use Illuminate\Support\Facades\DB;
use LogicException;

class Outbox
{
    /**
     * Record an event within the current database transaction.
     */
    public static function record(
        string $eventName,
        array $payload
    ): OutboxMessage {
        if (DB::transactionLevel() < 1) {
            throw new LogicException(
                'Outbox messages must be recorded inside a database transaction.'
            );
        }

        return OutboxMessage::create([
            'event_name' => $eventName,
            'payload' => $payload,
        ]);
    }
}
