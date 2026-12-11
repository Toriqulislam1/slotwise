<?php

namespace App\Notifications;

use App\Models\Appointment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentCancelledNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Appointment $appointment,
        public string $reason
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Appointment Cancelled: [{$this->appointment->reference_code}]")
            ->greeting("Hello {$this->appointment->customer_name},")
            ->line("Your appointment [{$this->appointment->reference_code}] scheduled for {$this->appointment->appointment_date->format('M d, Y')} has been cancelled.")
            ->line("**Cancellation Reason:** {$this->reason}")
            ->action('Book Another Appointment', (string) config('app.frontend_url'))
            ->line('If this cancellation was in error, please contact our support desk.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'appointment_cancelled',
            'appointment_id' => $this->appointment->id,
            'reference_code' => $this->appointment->reference_code,
            'reason' => $this->reason,
            'message' => "Appointment [{$this->appointment->reference_code}] was cancelled.",
        ];
    }
}
