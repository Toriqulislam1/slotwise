<?php

namespace App\Notifications;

use App\Models\QueueToken;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class QueueTokenIssuedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public QueueToken $token
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'token_issued',
            'token_id' => $this->token->id,
            'token_number' => $this->token->token_number,
            'service_name' => $this->token->service->name,
            'priority' => $this->token->priority,
            'message' => "Queue Token {$this->token->token_number} issued for {$this->token->service->name}.",
        ];
    }
}
