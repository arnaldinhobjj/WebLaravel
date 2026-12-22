<?php

namespace App\Console\Commands;

use App\Support\Webhooks;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('webhooks:retry')]
#[Description('Sends again the webhook posts that failed, once their wait is over')]
class RetryWebhooks extends Command
{
    public function handle(Webhooks $webhooks): int
    {
        $counts = $webhooks->retryDue();
        $this->info("Delivered {$counts['delivered']}, failed again {$counts['failed']}, gave up on {$counts['dropped']}.");

        return self::SUCCESS;
    }
}
