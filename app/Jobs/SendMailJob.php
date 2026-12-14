<?php

namespace App\Jobs;

use App\Services\MailService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendMailJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120, 600];

    public function __construct(public string $to, public string $subject, public string $body, public ?string $toName = null) {}

    public function handle(MailService $mail): void
    {
        if (! $mail->isEnabled()) {
            return;
        }
        $mail->send($this->to, $this->subject, $this->body, $this->toName);
    }
}
