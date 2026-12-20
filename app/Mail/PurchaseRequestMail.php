<?php

namespace App\Mail;

use App\Models\Business;
use App\Models\Party;
use App\Models\PurchaseRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\Mime\Address as SymfonyAddress;

class PurchaseRequestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public PurchaseRequest $purchaseRequest,
        public ?Business $business,
        public ?Party $supplier,
        public array $items = [],
        public ?string $storeEmail = null
    ) {}

    public function envelope(): Envelope
    {
        $storeName = $this->business?->companyName ?: config('mail.from.name', config('app.name', 'Store'));
        $fromAddress = (string) config('mail.from.address', 'noreply@castack.in');
        $fromName = (string) ($this->business?->companyName ?: config('mail.from.name', 'Castack'));
        $senderAddress = (string) config('mail.sender.address', '');
        $senderName = (string) config('mail.sender.name', $fromName);

        $replyTo = $senderAddress !== '' ? [new Address($senderAddress, $senderName)] : [];
        $using = [];

        if ($senderAddress !== '') {
            $using[] = function ($message) use ($senderAddress, $senderName) {
                $message->sender(new SymfonyAddress($senderAddress, $senderName));
            };
        }

        return new Envelope(
            from: new Address($fromAddress, $fromName),
            replyTo: $replyTo,
            using: $using,
            subject: "Purchase Request {$this->purchaseRequest->request_no} - {$storeName}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.purchase-request',
        );
    }
}
