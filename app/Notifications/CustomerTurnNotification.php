<?php

namespace App\Notifications;

use App\Models\QueueToken;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CustomerTurnNotification extends Notification implements ShouldQueue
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
            'type' => 'customer_turn',
            'token_id' => $this->token->id,
            'token_number' => $this->token->token_number,
            'counter_number' => $this->token->counter_number,
            'message' => "It is your turn! Token {$this->token->token_number} called to {$this->token->counter_number}.",
        ];
    }
}
