<?php

namespace App\Notifications;

use App\Models\PaymentRequest;
use App\Models\PaymentRequestApproval;
use App\Models\User;

/**
 * What happened to a payment request, for the people involved in it: the
 * requester, and (for a rejection, payment or cancellation) the approvers who
 * already acted on it, Finance or whoever was due to act next.
 *
 * Decisions: step_approved (one step of several done), approved (fully),
 * rejected (with the reason), paid, cancelled. The requester gets wording
 * addressed to them; everyone else gets a neutral account of the change.
 */
class PaymentRequestDecided extends PaymentRequestNotification
{
    public function __construct(
        PaymentRequest $paymentRequest,
        public string $decision,
        public User $by,
        public ?string $comment = null,
        public ?PaymentRequestApproval $step = null,
    ) {
        parent::__construct($paymentRequest);
    }

    public function toArray(object $notifiable): array
    {
        $pr = $this->paymentRequest;
        $isRequester = ($notifiable->id ?? null) === $pr->requested_by;
        $what = "{$pr->reference_number} ({$this->amountText()} to {$pr->payeeLabel()})";
        $reason = $this->comment ? " Reason: \"{$this->comment}\"." : '';

        [$title, $body] = match ($this->decision) {
            'step_approved' => ['Payment request approval progress', $this->stepApprovedBody($what)],
            'approved' => ['Payment request approved', "{$what} is fully approved and waiting for payment."],
            'rejected' => ['Payment request rejected', "{$this->by->name} rejected {$what}.{$reason}".($isRequester
                ? ' You can change it and submit it again.'
                : ' It has gone back to the requester, who may change it and submit it again.')],
            'cancelled' => ['Payment request cancelled', "{$this->by->name} cancelled {$what}.{$reason} No further action is needed on it."],
            default => ['Payment request paid', "{$what} was paid by {$this->by->name}".($pr->payment_reference ? " (reference {$pr->payment_reference})" : '').'.'],
        };

        return [
            'title' => $title,
            'body' => $body,
            'link' => "/payment-requests/{$pr->id}",
            'category' => "payment_request_{$this->decision}",
        ];
    }

    private function stepApprovedBody(string $what): string
    {
        $done = $this->step ? "step {$this->step->sequence} ({$this->step->label})" : 'a step';
        $next = $this->paymentRequest->pendingApproval();

        return "{$this->by->name} approved {$done} of {$what}."
            .($this->comment ? " Comment: \"{$this->comment}\"." : '')
            .($next ? " It is now waiting for step {$next->sequence}: {$next->label}." : '');
    }
}
