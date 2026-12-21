<?php

namespace App\Services;

use App\Mail\BookingStoreFinalizedMail;
use App\Models\Booking;
use App\Models\BookingAuditLog;
use App\Models\BookingNotificationLog;
use App\Models\BookingStoreHandover;
use App\Models\StoreUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

class StoreBookingFinalizationService
{
    public function __construct(
        protected CurrencyService $currencyService,
        protected CollectionPaymentService $collectionPaymentService,
        protected StoreEarningsService $storeEarningsService,
    ) {}

    public function saveDraft(Booking $booking, StoreUser $storeUser): array
    {
        return DB::transaction(function () use ($booking, $storeUser) {
            /** @var Booking $locked */
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->assertStoreCanEdit($locked, $storeUser);

            $locked->forceFill([
                'store_draft_saved_at' => now(),
                'store_draft_saved_by' => $storeUser->id,
            ])->save();

            $pricing = $locked->getOperationalPricingSummary($this->currencyService, true);
            $paymentState = $this->collectionPaymentService->getPaymentState($locked);

            BookingAuditLog::create([
                'booking_id' => $locked->id,
                'actor_type' => 'store_user',
                'actor_id' => $storeUser->id,
                'actor_name' => $storeUser->name,
                'action' => 'store_draft_saved',
                'summary' => "Store draft saved by {$storeUser->name}.",
                'changes' => [
                    'store_user_id' => $storeUser->id,
                    'draft_total_minor' => $pricing['final_total_minor'] ?? 0,
                ],
            ]);

            return [
                'booking' => $locked->fresh(),
                'pricing' => $pricing,
                'payment_state' => $paymentState,
            ];
        });
    }

    public function finalize(Booking $booking, StoreUser $storeUser): array
    {
        $result = DB::transaction(function () use ($booking, $storeUser) {
            /** @var Booking $locked */
            $locked = Booking::query()->whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $this->assertStoreCanEdit($locked, $storeUser);

            $pricing = $locked->getOperationalPricingSummary($this->currencyService, true);
            if (! ($pricing['is_pricing_complete'] ?? false)) {
                throw ValidationException::withMessages([
                    'booking' => 'Operational item pricing must be complete before finalizing.',
                ]);
            }

            $now = now();
            $stages = is_array($locked->completed_operational_stages) ? $locked->completed_operational_stages : [];
            $stages[Booking::STATUS_FINALIZED] = [
                'completed_at' => $now->toIso8601String(),
                'store_user_id' => $storeUser->id,
            ];

            $locked->forceFill([
                'final_amount_minor' => (int) $pricing['final_total_minor'],
                'store_finalized_at' => $now,
                'store_finalized_by' => $storeUser->id,
                'completed_operational_stages' => $stages,
                'version' => ((int) $locked->version) + 1,
            ])->save();

            $this->storeEarningsService->getOrCreateSnapshotForBooking($locked, null);
            $paymentState = $this->collectionPaymentService->getPaymentState($locked);

            BookingAuditLog::create([
                'booking_id' => $locked->id,
                'actor_type' => 'store_user',
                'actor_id' => $storeUser->id,
                'actor_name' => $storeUser->name,
                'action' => 'store_finalized_booking',
                'summary' => "Booking finalized by Store user {$storeUser->name}.",
                'changes' => [
                    'store_user_id' => $storeUser->id,
                    'final_amount_minor' => (int) $pricing['final_total_minor'],
                    'outstanding_minor' => (int) ($paymentState['outstanding_minor'] ?? 0),
                ],
            ]);

            $log = BookingNotificationLog::firstOrCreate(
                ['idempotency_key' => "store_finalized:{$locked->id}"],
                [
                    'booking_id' => $locked->id,
                    'notification_type' => BookingNotificationLog::TYPE_STORE_FINALIZED,
                    'recipient_email' => $locked->customer_email ?: null,
                    'status' => $locked->customer_email
                        ? BookingNotificationLog::STATUS_PENDING
                        : BookingNotificationLog::STATUS_NO_RECIPIENT,
                    'triggered_by_type' => 'store_user',
                    'triggered_by_id' => $storeUser->id,
                    'metadata' => [
                        'final_amount_minor' => (int) $pricing['final_total_minor'],
                        'outstanding_minor' => (int) ($paymentState['outstanding_minor'] ?? 0),
                    ],
                ]
            );

            DB::afterCommit(function () use ($locked, $log) {
                $this->sendFinalizationNotification($locked->fresh(['assignedStore']), $log);
            });

            return [
                'booking' => $locked->fresh(),
                'pricing' => $pricing,
                'payment_state' => $paymentState,
                'notification_log' => $log,
            ];
        });

        return $result;
    }

    public function sendFinalizationNotification(
        Booking $booking,
        ?BookingNotificationLog $log = null,
        string $triggeredByType = 'store_user',
        ?int $triggeredById = null
    ): BookingNotificationLog {
        $recipient = trim((string) ($booking->customer_email ?? ''));
        $log ??= BookingNotificationLog::create([
            'booking_id' => $booking->id,
            'notification_type' => BookingNotificationLog::TYPE_STORE_FINALIZED,
            'recipient_email' => $recipient ?: null,
            'status' => $recipient ? BookingNotificationLog::STATUS_PENDING : BookingNotificationLog::STATUS_NO_RECIPIENT,
            'triggered_by_type' => $triggeredByType,
            'triggered_by_id' => $triggeredById,
        ]);

        if ($recipient === '' || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $log->update([
                'status' => BookingNotificationLog::STATUS_NO_RECIPIENT,
                'error_message' => 'No valid customer email address on booking.',
            ]);

            return $log;
        }

        $pricing = $booking->getOperationalPricingSummary($this->currencyService, true);
        $paymentState = $this->collectionPaymentService->getPaymentState($booking);
        $currency = $booking->currency ?: 'GBP';
        $finalTotalMinor = (int) ($booking->final_amount_minor ?? $pricing['final_total_minor'] ?? 0);
        $outstandingMinor = (int) ($paymentState['outstanding_minor'] ?? 0);
        $alreadyCoveredMinor = max(0, $finalTotalMinor - $outstandingMinor);

        $summary = [
            'items_subtotal_minor' => (int) ($pricing['items_subtotal_minor'] ?? 0),
            'discount_minor' => (int) ($pricing['discount_minor'] ?? 0),
            'fees_minor' => (int) (($pricing['service_fee_minor'] ?? 0) + ($pricing['collection_delivery_fee_minor'] ?? 0)),
            'final_total_minor' => $finalTotalMinor,
            'already_covered_minor' => $alreadyCoveredMinor,
            'outstanding_minor' => $outstandingMinor,
            'formatted' => [
                'items_subtotal' => $this->currencyService->formatMinor((int) ($pricing['items_subtotal_minor'] ?? 0), $currency),
                'discount' => $this->currencyService->formatMinor((int) ($pricing['discount_minor'] ?? 0), $currency),
                'fees' => $this->currencyService->formatMinor((int) (($pricing['service_fee_minor'] ?? 0) + ($pricing['collection_delivery_fee_minor'] ?? 0)), $currency),
                'final_total' => $this->currencyService->formatMinor($finalTotalMinor, $currency),
                'already_covered' => $this->currencyService->formatMinor($alreadyCoveredMinor, $currency),
                'outstanding' => $this->currencyService->formatMinor($outstandingMinor, $currency),
            ],
        ];

        $orderUrl = route('orders.show', ['reference' => $booking->reference]);
        $mailable = new BookingStoreFinalizedMail($booking, $summary, $orderUrl);
        $subject = $outstandingMinor > 0
            ? "Fresh Go — Your Booking {$booking->reference} Is Finalized | Payment Ready"
            : "Fresh Go — Your Booking {$booking->reference} Is Finalized | No Payment Due";

        try {
            $log->update([
                'recipient_email' => $recipient,
                'subject' => $subject,
                'status' => BookingNotificationLog::STATUS_QUEUED,
                'queued_at' => now(),
                'attempts' => ((int) $log->attempts) + 1,
            ]);

            Mail::to($recipient)->send($mailable);

            $log->update([
                'status' => BookingNotificationLog::STATUS_SENT,
                'sent_at' => now(),
                'error_message' => null,
            ]);
        } catch (Throwable $e) {
            Log::error('Failed sending BookingStoreFinalizedMail', [
                'booking_id' => $booking->id,
                'error' => $e->getMessage(),
            ]);
            $log->update([
                'status' => BookingNotificationLog::STATUS_FAILED,
                'failed_at' => now(),
                'error_message' => $e->getMessage(),
            ]);
        }

        return $log;
    }

    protected function assertStoreCanEdit(Booking $booking, StoreUser $storeUser): void
    {
        if ($booking->cancelled_at !== null || $booking->booking_status === Booking::STATUS_CANCELLED) {
            throw ValidationException::withMessages([
                'booking' => 'Cancelled bookings cannot be edited or finalized.',
            ]);
        }

        if ((int) $booking->assigned_store_id !== (int) $storeUser->store_id) {
            throw ValidationException::withMessages([
                'booking' => 'You are not authorized to finalize this booking.',
            ]);
        }

        if ($booking->isStoreFinalized()) {
            throw ValidationException::withMessages([
                'booking' => 'This booking has already been finalized by the Store.',
            ]);
        }

        if ($booking->isStoreFinalizationWorkflow()) {
            $acceptedHandover = $booking->storeHandovers()
                ->where('store_id', $storeUser->store_id)
                ->where('status', BookingStoreHandover::STATUS_ACCEPTED)
                ->exists();

            if (! $acceptedHandover) {
                throw ValidationException::withMessages([
                    'booking' => 'Store must accept the physical handover before editing or finalizing this booking.',
                ]);
            }
        }
    }
}
