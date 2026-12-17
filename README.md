
# Laravel Transactional Outbox

A reusable implementation of the Transactional Outbox Pattern for Laravel applications.

It stores application events in the same database transaction as business data. A separate Artisan command processes pending events and dispatches them through Laravel's event system.

## Features

- Store events inside database transactions.
- Prevent events from being stored when the business transaction rolls back.
- Process pending outbox messages.
- Track published messages.
- Retry failed message processing.
- Store processing errors.
- Support custom event names and JSON payloads.
- No additional package dependencies.

## Requirements

- PHP 8.3+
- Laravel 13.x
- A supported Laravel database connection.

## Installation

Copy the repository files into the corresponding directories of your Laravel application.

Run the migration:

```bash
php artisan migrate
```

## Recording an event

Always record an outbox message inside the same database transaction as the business operation.

```php
use App\Support\Outbox;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

DB::transaction(function () use ($request) {
    $order = Order::create([
        'user_id' => auth()->id(),
        'total' => $request->input('total'),
    ]);

    Outbox::record('order.created', [
        'order_id' => $order->id,
        'user_id' => $order->user_id,
        'total' => $order->total,
    ]);
});
```

If the transaction rolls back, both the order and its outbox message are rolled back.

Calling `Outbox::record()` outside a database transaction throws a `LogicException`.

## Processing pending messages

Run:

```bash
php artisan outbox:process
```

By default, the command processes up to 100 pending messages.

Set a custom limit:

```bash
php artisan outbox:process --limit=500
```

## Listening for outbox events

Create a listener for `OutboxMessageReady`.

```php
<?php

namespace App\Listeners;

use App\Events\OutboxMessageReady;

class HandleOrderCreated
{
    public function handle(OutboxMessageReady $event): void
    {
        if ($event->message->event_name !== 'order.created') {
            return;
        }

        $payload = $event->message->payload;

        // Perform the required application operation.
    }
}
```

Register the listener using Laravel's event discovery or your application's event registration configuration.

For queued listeners, implement `ShouldQueueAfterCommit` so the listener does not process data before the transaction commits.

## Scheduling

The command can be scheduled to run periodically.

Add this to your application's `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('outbox:process --limit=100')
    ->everyMinute();
```

Ensure Laravel's scheduler is running on your server.

## Message lifecycle

1. A business operation starts a database transaction.
2. The application writes an outbox message.
3. The transaction commits.
4. The processing command finds pending messages.
5. Laravel dispatches an `OutboxMessageReady` event.
6. The message is marked as published.
7. Failed processing remains pending for a later retry.

## Important considerations

- Use idempotent event listeners because processing may happen more than once.
- Protect access to the outbox table.
- Monitor messages that repeatedly fail.
- Configure an appropriate scheduler frequency.
- Keep payloads small and avoid storing secrets.
- This implementation provides at-least-once processing, not exactly-once delivery.
- External services should have their own idempotency safeguards.

## Testing

Run:

```bash
php artisan test --filter=OutboxTest
```

## License

MIT
