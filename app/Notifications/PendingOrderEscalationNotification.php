<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PendingOrderEscalationNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Order $order,
        public readonly string $stage, // 'approaching_deadline' | 'expired_released'
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = $this->stage === 'expired_released'
            ? "Expired Hold Released: Order {$this->order->order_number}"
            : "Action Needed: Confirm Pending Order {$this->order->order_number}";

        $body = $this->stage === 'expired_released'
            ? "Unconfirmed offline order {$this->order->order_number} exceeded the configured confirmation deadline. Reserved stock has been released and the order was cancelled."
            : "Pending offline order {$this->order->order_number} is approaching its confirmation deadline. Please confirm or cancel it in Filament before reserved stock is auto-released.";

        return (new MailMessage)
            ->subject($subject)
            ->line($body);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'branch_id' => $this->order->branch_id,
            'stage' => $this->stage,
        ];
    }
}
