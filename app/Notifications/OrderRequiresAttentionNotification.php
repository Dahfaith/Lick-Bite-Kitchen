<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderRequiresAttentionNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Order $order,
        public readonly string $reason,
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
        return (new MailMessage)
            ->subject("URGENT: Order {$this->order->order_number} Requires Attention")
            ->line("Order {$this->order->order_number} has a verified Paystack payment (₦".number_format((float) $this->order->total, 2).'), but requested stock is no longer available.')
            ->line("Reason: {$this->reason}")
            ->line('Please review this order in Filament to either restock/transfer inventory and confirm, or cancel and process a manual Paystack refund.');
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
            'total' => (float) $this->order->total,
            'reason' => $this->reason,
        ];
    }
}
