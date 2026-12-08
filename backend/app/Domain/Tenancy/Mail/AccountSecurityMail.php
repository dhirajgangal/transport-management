<?php

namespace App\Domain\Tenancy\Mail;

use Illuminate\Mail\Mailable;

/**
 * Codes, PIN links and security notices. Sent at once on purpose: queueing would store the code or
 * link in the jobs table.
 */
class AccountSecurityMail extends Mailable
{
    public function __construct(
        public readonly string $type,
        public readonly string $name,
        public readonly ?string $code = null,
        public readonly ?string $url = null,
        public readonly ?int $minutes = null,
    ) {}

    public function build(): self
    {
        return $this->subject(__('account.'.$this->type.'.subject'))->view('mail.account');
    }
}
