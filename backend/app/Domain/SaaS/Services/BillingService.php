<?php

namespace App\Domain\SaaS\Services;

use App\Domain\Platform\Services\PlatformNotificationService;
use App\Domain\SaaS\Enums\SubscriptionStatus;
use App\Domain\SaaS\Exceptions\SaaSException;
use App\Domain\SaaS\Models\SaasInvoice;
use App\Domain\SaaS\Models\SaasInvoiceLine;
use App\Domain\SaaS\Models\SaasPaymentAttempt;
use App\Domain\SaaS\Models\SaasPaymentProviderEvent;
use App\Domain\SaaS\Models\SaasSubscription;
use App\Domain\SaaS\Payments\PaymentProviderContract;
use App\Domain\Shared\Support\Money;
use App\Domain\Tenancy\Services\AuditLogger;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class BillingService
{
    public function __construct(
        private readonly PaymentProviderContract $provider,
        private readonly SubscriptionLifecycleService $lifecycle,
        private readonly AuditLogger $auditLogger,
        private readonly PlatformNotificationService $notifications,
    ) {}

    public function issueInvoiceForSubscription(SaasSubscription $subscription, User $actor): SaasInvoice
    {
        $this->lifecycle->assertBillable($subscription);
        if ($subscription->price_snapshot === null) {
            throw new SaaSException('Subscription has no price snapshot.', 'saas_invoice_price_missing', 422);
        }

        return DB::transaction(function () use ($subscription, $actor) {
            // One issuer at a time per subscription; parallel inserts of one number would deadlock.
            SaasSubscription::withoutGlobalScopes()->whereKey($subscription->id)->lockForUpdate()->value('id');
            $amount = Money::normalize((string) $subscription->price_snapshot);
            $invoice = $this->createNumbered('SAAS-'.$subscription->company_id.'-'.now()->format('YmdHis').'-'.$subscription->id, [
                'company_id' => $subscription->company_id,
                'saas_subscription_id' => $subscription->id,
                'currency' => $subscription->currency,
                'subtotal' => $amount,
                'tax_total' => '0.00',
                'total' => $amount,
                'status' => 'issued',
                'issued_at' => now(),
                'due_at' => now()->addDays(7),
                'price_snapshot' => [
                    'amount' => $amount,
                    'currency' => $subscription->currency,
                    'billing_interval' => $subscription->billing_interval?->value,
                    'plan_version_id' => $subscription->saas_plan_version_id,
                ],
            ]);
            SaasInvoiceLine::query()->create([
                'saas_invoice_id' => $invoice->id,
                'description' => 'Subscription '.$subscription->billing_interval?->value,
                'quantity' => '1.00',
                'unit_amount' => $amount,
                'line_total' => $amount,
            ]);
            $this->auditLogger->log('saas.invoice.issued', $actor, $subscription->company_id, $invoice);
            $this->notifications->paymentPending($invoice);

            return $invoice->fresh(['lines']);
        });
    }

    /**
     * A second invoice for the same subscription in the same second takes a -2, -3 … suffix.
     * The unique index decides, so parallel requests cannot both keep one number.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createNumbered(string $base, array $attributes): SaasInvoice
    {
        $sequence = 1;
        while (true) {
            try {
                return SaasInvoice::query()->create($attributes + [
                    'invoice_number' => $sequence === 1 ? $base : $base.'-'.$sequence,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                if (++$sequence > 100 || ! str_contains($e->getMessage(), 'saas_inv_number_uq')) {
                    throw $e;
                }
            }
        }
    }

    public function recordManualPayment(SaasInvoice $invoice, User $actor, string $reference): SaasPaymentAttempt
    {
        return DB::transaction(function () use ($invoice, $actor, $reference) {
            $locked = SaasInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'issued') {
                throw new SaaSException(
                    'Only an issued invoice can be marked paid.',
                    $locked->status === 'paid' ? 'saas_invoice_already_paid' : 'saas_invoice_not_payable',
                    422,
                );
            }
            $openAttempts = SaasPaymentAttempt::query()
                ->where('saas_invoice_id', $locked->id)
                ->whereIn('status', ['succeeded', 'verified', 'paid', 'pending'])
                ->lockForUpdate()
                ->get();
            if ($openAttempts->isNotEmpty()) {
                throw new SaaSException(
                    'This invoice already has a payment. A second payment would duplicate or exceed it.',
                    'saas_invoice_already_paid',
                    422,
                );
            }

            $attempt = SaasPaymentAttempt::query()->create([
                'company_id' => $locked->company_id,
                'saas_subscription_id' => $locked->saas_subscription_id,
                'saas_invoice_id' => $locked->id,
                'provider' => 'manual',
                'provider_reference' => $reference,
                'currency' => $locked->currency,
                'amount' => Money::normalize((string) $locked->total),
                'status' => 'succeeded',
                'verified_at' => now(),
                'verified_payload' => ['source' => 'platform_manual'],
            ]);
            $locked->forceFill(['status' => 'paid', 'paid_at' => now()])->save();
            $this->auditLogger->log('saas.payment.manual', $actor, $locked->company_id, $attempt);

            return $attempt;
        });
    }

    /**
     * @return array{attempt: SaasPaymentAttempt, checkout: array<string, mixed>}
     */
    public function prepareCheckoutPayment(SaasSubscription $subscription, SaasInvoice $invoice, User $actor): array
    {
        if ((bool) config('saas.live_gateway_enabled')) {
            throw new SaaSException(
                'Live payment gateway is not approved for this environment.',
                'saas_live_gateway_blocked',
                422,
            );
        }

        $prepared = $this->provider->prepareCheckout([
            'amount' => Money::normalize((string) $invoice->total),
            'currency' => $invoice->currency,
            'invoice_uuid' => $invoice->uuid,
            'subscription_uuid' => $subscription->uuid,
        ]);

        $attempt = SaasPaymentAttempt::query()->create([
            'company_id' => $subscription->company_id,
            'saas_subscription_id' => $subscription->id,
            'saas_invoice_id' => $invoice->id,
            'provider' => $this->provider->name(),
            'provider_reference' => $prepared['provider_reference'],
            'currency' => $invoice->currency,
            'amount' => Money::normalize((string) $invoice->total),
            'status' => 'pending',
            'request_payload' => $prepared['checkout_payload'],
        ]);

        $this->auditLogger->log('saas.payment.checkout_prepared', $actor, $subscription->company_id, $attempt);

        return ['attempt' => $attempt, 'checkout' => $prepared['checkout_payload']];
    }

    /**
     * Never activate from client-side success alone — only verified provider events.
     *
     * @param  array<string, mixed>  $headers
     * @param  array<string, mixed>  $payload
     */
    public function handleProviderEvent(array $headers, array $payload, ?User $actor = null): SaasPaymentAttempt
    {
        $verified = $this->provider->verifyEvent($headers, $payload);

        return DB::transaction(function () use ($verified, $payload, $actor) {
            $existingEvent = SaasPaymentProviderEvent::query()
                ->where('provider', $this->provider->name())
                ->where('event_id', $verified['event_id'])
                ->lockForUpdate()
                ->first();
            if ($existingEvent !== null) {
                if ($existingEvent->saas_payment_attempt_id) {
                    return SaasPaymentAttempt::query()->whereKey($existingEvent->saas_payment_attempt_id)->firstOrFail();
                }
                throw new SaaSException('Duplicate provider event already processed.', 'saas_payment_event_duplicate', 409);
            }

            $attempt = SaasPaymentAttempt::query()
                ->where('provider', $this->provider->name())
                ->where('provider_reference', $verified['provider_reference'])
                ->lockForUpdate()
                ->first();
            if ($attempt === null) {
                throw new SaaSException('Payment attempt not found.', 'saas_payment_attempt_missing', 404);
            }

            $event = SaasPaymentProviderEvent::query()->create([
                'provider' => $this->provider->name(),
                'event_id' => $verified['event_id'],
                'event_type' => $verified['event_type'],
                'signature_status' => 'verified',
                'payload' => $payload,
                'saas_payment_attempt_id' => $attempt->id,
                'processing_status' => 'received',
            ]);

            if (strtoupper($verified['currency']) !== strtoupper($attempt->currency)) {
                $event->forceFill(['processing_status' => 'failed', 'error_code' => 'currency_mismatch'])->save();
                $attempt->forceFill(['status' => 'rejected', 'failure_code' => 'currency_mismatch'])->save();
                throw new SaaSException('Payment currency mismatch.', 'saas_payment_currency_mismatch', 422);
            }
            if (Money::compare(Money::normalize($verified['amount']), Money::normalize((string) $attempt->amount)) !== 0) {
                $event->forceFill(['processing_status' => 'failed', 'error_code' => 'amount_mismatch'])->save();
                $attempt->forceFill(['status' => 'rejected', 'failure_code' => 'amount_mismatch'])->save();
                throw new SaaSException('Payment amount mismatch.', 'saas_payment_amount_mismatch', 422);
            }

            if ($verified['status'] !== 'verified' && $verified['status'] !== 'paid') {
                $event->forceFill(['processing_status' => 'failed', 'error_code' => 'status_not_paid'])->save();
                $attempt->forceFill(['status' => 'failed', 'failure_code' => 'status_not_paid'])->save();
                if ($attempt->saas_subscription_id) {
                    $sub = SaasSubscription::query()->whereKey($attempt->saas_subscription_id)->first();
                    if ($sub !== null && ! $this->isSuperseded($sub)) {
                        $this->lifecycle->markPastDue($sub, $actor);
                    }
                }
                throw new SaaSException('Payment not verified as paid.', 'saas_payment_not_paid', 422);
            }

            $attempt->forceFill([
                'status' => 'verified',
                'verified_payload' => $verified,
                'verified_at' => now(),
            ])->save();

            if ($attempt->saas_invoice_id) {
                SaasInvoice::query()->whereKey($attempt->saas_invoice_id)->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                ]);
            }

            if ($attempt->saas_subscription_id) {
                $sub = SaasSubscription::query()->whereKey($attempt->saas_subscription_id)->firstOrFail();
                // A late payment for a replaced subscription is recorded, but does not bring it back.
                if (! $this->isSuperseded($sub)) {
                    $this->lifecycle->activatePaid($sub, $actor);
                }
            }

            $event->forceFill(['processing_status' => 'processed'])->save();
            if ($actor !== null) {
                $this->auditLogger->log('saas.payment.verified', $actor, $attempt->company_id, $attempt);
            }

            return $attempt->fresh();
        });
    }

    private function isSuperseded(SaasSubscription $subscription): bool
    {
        return $subscription->status === SubscriptionStatus::Cancelled
            && str_starts_with((string) $subscription->cancel_reason, 'superseded_by_');
    }
}
