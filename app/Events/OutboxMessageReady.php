
<?php

namespace App\Events;

use App\Models\OutboxMessage;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OutboxMessageReady
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public OutboxMessage $message
    ) {}
}
