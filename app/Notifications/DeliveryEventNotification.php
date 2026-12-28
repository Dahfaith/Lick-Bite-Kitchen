<?php

namespace App\Notifications;

use App\Models\Order;
use App\Models\RiderAssignment;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DeliveryEventNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Order $order,
        public readonly RiderAssignment $assignment,
        public readonly string $eventType,
        public readonly string $recipientRole = 'customer',
        public readonly ?string $detail = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        // Guest orders routed via AnonymousNotifiable only support mail; authenticated users get mail + database.
        if (method_exists($notifiable, 'routeNotificationFor') && ! method_exists($notifiable, 'notifications')) {
            return ['mail'];
        }

        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $brandName = $this->order->business->name ?? 'Lick & Bite Platform';
        $subject = $this->subjectLine($brandName);
        $message = (new MailMessage)
            ->subject($subject)
            ->line($this->headline());

        if ($this->detail !== null && $this->detail !== '') {
            $message->line($this->detail);
        }

        $message->line("Order Number: {$this->order->order_number}");

        if ($this->order->branch !== null) {
            $message->line("Branch: {$this->order->branch->name}");
        }

        if ($this->assignment->rider?->user !== null) {
            $message->line("Dispatch Rider: {$this->assignment->rider->user->name} ({$this->assignment->rider->phone})");
        }

        return $message;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'delivery_event',
            'event' => $this->eventType,
            'recipient_role' => $this->recipientRole,
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'assignment_id' => $this->assignment->id,
            'assignment_status' => $this->assignment->status->value,
            'business_id' => $this->order->business_id,
            'branch_id' => $this->order->branch_id,
            'detail' => $this->detail,
            'message' => $this->headline(),
        ];
    }

    private function subjectLine(string $brandName): string
    {
        return match ($this->eventType) {
            'assigned' => "[{$brandName}] Rider Assigned — Order {$this->order->order_number}",
            'reassigned' => "[{$brandName}] Delivery Reassigned — Order {$this->order->order_number}",
            'picked_up' => "[{$brandName}] Order Picked Up — {$this->order->order_number}",
            'in_transit' => "[{$brandName}] Out for Delivery — {$this->order->order_number}",
            'delivered' => "[{$brandName}] Order Delivered — {$this->order->order_number}",
            'failed' => "[{$brandName}] Delivery Attempt Failed — {$this->order->order_number}",
            default => "[{$brandName}] Delivery Update — {$this->order->order_number}",
        };
    }

    private function headline(): string
    {
        return match ($this->eventType) {
            'assigned' => $this->recipientRole === 'rider'
                ? "You have been assigned to deliver order {$this->order->order_number}."
                : "A dispatch rider has been assigned to your order {$this->order->order_number}.",
            'reassigned' => $this->recipientRole === 'rider'
                ? "Delivery assignment for order {$this->order->order_number} has been updated."
                : "Your delivery for order {$this->order->order_number} has been reassigned to another rider.",
            'picked_up' => "Your order {$this->order->order_number} has been picked up by the dispatch rider.",
            'in_transit' => "Your order {$this->order->order_number} is now out for delivery. You can track live updates from your order tracking page.",
            'delivered' => "Your order {$this->order->order_number} has been delivered. Thank you for ordering with us!",
            'failed' => "A delivery attempt for order {$this->order->order_number} was unsuccessful.",
            default => "There is a delivery update for order {$this->order->order_number}.",
        };
    }
}
