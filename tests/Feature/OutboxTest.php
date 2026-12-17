
<?php

namespace Tests\Feature;

use App\Events\OutboxMessageReady;
use App\Models\OutboxMessage;
use App\Support\Outbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;
use RuntimeException;

class OutboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_records_an_outbox_message(): void
    {
        DB::transaction(function () {
            Outbox::record('order.created', [
                'order_id' => 100,
                'total' => 1500,
            ]);
        });

        $this->assertDatabaseHas('outbox_messages', [
            'event_name' => 'order.created',
        ]);

        $message = OutboxMessage::firstOrFail();

        $this->assertSame(100, $message->payload['order_id']);
        $this->assertSame(1500, $message->payload['total']);
        $this->assertNull($message->published_at);
    }

    public function test_it_rolls_back_outbox_messages_with_transaction(): void
    {
        try {
            DB::transaction(function () {
                Outbox::record('order.created', [
                    'order_id' => 101,
                ]);

                throw new RuntimeException('Rollback transaction.');
            });
        } catch (RuntimeException) {
            // Expected rollback.
        }

        $this->assertDatabaseMissing('outbox_messages', [
            'event_name' => 'order.created',
        ]);
    }

    public function test_it_dispatches_pending_messages(): void
    {
        Event::fake([OutboxMessageReady::class]);

        DB::transaction(function () {
            Outbox::record('order.created', [
                'order_id' => 200,
            ]);
        });

        $exitCode = Artisan::call('outbox:process');

        $this->assertSame(0, $exitCode);

        Event::assertDispatched(
            OutboxMessageReady::class,
            fn ($event) => $event->message->event_name === 'order.created'
        );

        $this->assertNotNull(
            OutboxMessage::firstOrFail()->published_at
        );
    }

    public function test_it_does_not_process_published_messages_again(): void
    {
        Event::fake([OutboxMessageReady::class]);

        DB::transaction(function () {
            Outbox::record('order.created', [
                'order_id' => 300,
            ]);
        });

        Artisan::call('outbox:process');
        Artisan::call('outbox:process');

        Event::assertDispatchedTimes(
            OutboxMessageReady::class,
            1
        );
    }

    public function test_it_validates_the_processing_limit(): void
    {
        $exitCode = Artisan::call('outbox:process', [
            '--limit' => 0,
        ]);

        $this->assertSame(1, $exitCode);
    }
}
