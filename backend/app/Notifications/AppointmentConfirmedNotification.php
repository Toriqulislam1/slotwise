<?php

namespace App\Notifications;

use App\Models\Appointment;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentConfirmedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Appointment $appointment
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $time = Carbon::parse($this->appointment->start_time)->format('h:i A');
        $date = $this->appointment->appointment_date->format('l, F d, Y');

        return (new MailMessage)
            ->subject("Appointment Confirmed: [{$this->appointment->reference_code}]")
            ->greeting("Hello {$this->appointment->customer_name},")
            ->line('Your appointment has been successfully scheduled at SlotWise.')
            ->line("**Reference Code:** {$this->appointment->reference_code}")
            ->line("**Facility:** {$this->appointment->branch->name}")
            ->line("**Service:** {$this->appointment->service->name}")
            ->line('**Doctor / Specialist:** '.($this->appointment->provider?->name ?? 'Assigned Specialist'))
            ->line("**Date & Time:** {$date} at {$time}")
            ->action('View My Appointments', (string) config('app.frontend_url'))
            ->line('Please arrive 10 minutes prior to your scheduled time to complete counter check-in.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'appointment_confirmed',
            'appointment_id' => $this->appointment->id,
            'reference_code' => $this->appointment->reference_code,
            'service_name' => $this->appointment->service->name,
            'branch_name' => $this->appointment->branch->name,
            'appointment_date' => $this->appointment->appointment_date->toDateString(),
            'start_time' => $this->appointment->start_time,
            'message' => "Appointment confirmed for {$this->appointment->service->name} on {$this->appointment->appointment_date->format('M d')}.",
        ];
    }
}
