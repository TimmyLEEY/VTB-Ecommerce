<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(

            subject:
                'Your VTB order is confirmed | '
                . $this->order->order_number,

        );
    }

    public function content(): Content
    {
        return new Content(

            view: 'emails.orders.confirmation',

            with: [

                'order' => $this->order,

                'confirmationUrl' => route(

                    'checkout.confirmation',

                    $this->order->public_id

                ),

            ],

        );
    }

    public function attachments(): array
    {
        return [];
    }
}