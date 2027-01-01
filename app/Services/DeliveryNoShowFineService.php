<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingAuditLog;
use App\Models\CustomerWallet;
use App\Models\CustomerWalletTransaction;
use App\Models\OperationalFineIncident;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Admin\Models\Setting;

class DeliveryNoShowFineService
{
    public const SETTING_ENABLED = 'delivery_no_show_fines_enabled';
    public const SETTING_DP_COLLECTION_MINOR = 'fine_dp_collection_failure_minor';
    public const SETTING_DP_FINAL_DELIVERY_MINOR = 'fine_dp_final_delivery_failure_minor';
    public const SETTING_CUST_MISSED_COLLECTION_MINOR = 'fine_cust_missed_collection_minor';
    public const SETTING_CUST_MISSED_FINAL_DELIVERY_MINOR = 'fine_cust_missed_final_delivery_minor';
    public const SETTING_WAITING_MINUTES = 'delivery_no_show_waiting_minutes';
    public const SETTING_MIN_CONTACT_ATTEMPTS = 'delivery_no_show_min_contacts';
    public const SETTING_UPDATED_BY = 'delivery_no_show_fines_updated_by';
    public const SETTING_UPDATED_AT = 'delivery_no_show_fines_updated_at';

    public function isEnabled(): bool
    {
        return (string) Setting::get(self::SETTING_ENABLED, '0') === '1';
    }

    public function getWaitingMinutes(): int
    {
        return max(1, (int) Setting::get(self::SETTING_WAITING_MINUTES, 10));
    }

    public function getMinContactAttempts(): int
    {
        return max(1, (int) Setting::get(self::SETTING_MIN_CONTACT_ATTEMPTS, 2));
    }

    public function getFineMinor(string $fineType): ?int
    {
        $key = match ($fineType) {
            OperationalFineIncident::FINE_DP_COLLECTION => self::SETTING_DP_COLLECTION_MINOR,
            OperationalFineIncident::FINE_DP_FINAL_DELIVERY => self::SETTING_DP_FINAL_DELIVERY_MINOR,
            OperationalFineIncident::FINE_CUST_MISSED_COLLECTION => self::SETTING_CUST_MISSED_COLLECTION_MINOR,
            default => null,
        };

        if (! $key) {
            return null;
        }

        $val = Setting::get($key);

        return ($val === null || $val === '') ? null : max(0, (int) $val);
    }

    public function recordIncident(array $data): OperationalFineIncident
    {
        $fineType = (string) $data['fine_type'];
        $configuredMinor = ($fineType === OperationalFineIncident::FINE_CUST_MISSED_FINAL_DELIVERY || ! $this->isEnabled())
            ? 0
            : $this->getFineMinor($fineType);

        return OperationalFineIncident::create([
            'incident_reference' => 'INC-' . strtoupper(Str::random(8)),
            'booking_id' => $data['booking_id'],
            'assignment_id' => $data['assignment_id'] ?? null,
            'delivery_person_id' => $data['delivery_person_id'] ?? null,
            'user_id' => $data['user_id'] ?? null,
            'job_type' => $data['job_type'],
            'fine_type' => $fineType,
            'responsible_party' => $data['responsible_party'],
            'status' => OperationalFineIncident::STATUS_REPORTED,
            'configured_fine_minor' => $configuredMinor,
            'assessed_minor' => $configuredMinor ?? 0,
            'collected_minor' => 0,
            'outstanding_minor' => $configuredMinor ?? 0,
            'currency' => strtoupper((string) ($data['currency'] ?? currencyCode())),
            'arrived_at' => $data['arrived_at'] ?? null,
            'contact_attempts_count' => (int) ($data['contact_attempts_count'] ?? 0),
            'waited_minutes' => (int) ($data['waited_minutes'] ?? 0),
            'reason' => $data['reason'],
            'evidence' => $data['evidence'] ?? null,
            'reported_by_id' => $data['reported_by_id'] ?? null,
            'reported_by_type' => $data['reported_by_type'] ?? 'admin',
            'idempotency_key' => $data['idempotency_key'] ?? null,
        ]);
    }

    public function approveAndSettle(
        OperationalFineIncident $incident,
        int $adminId,
        ?string $adminNotes = null,
        bool $authorizeWalletDebit = false
    ): OperationalFineIncident {
        if ($incident->fine_type === OperationalFineIncident::FINE_CUST_MISSED_FINAL_DELIVERY) {
            throw new \InvalidArgumentException('Customer Missed Final Delivery Fine is prohibited under the current policy.');
        }

        return DB::transaction(function () use ($incident, $adminId, $adminNotes, $authorizeWalletDebit) {
            /** @var OperationalFineIncident $locked */
            $locked = OperationalFineIncident::whereKey($incident->id)->lockForUpdate()->firstOrFail();

            if (in_array($locked->status, [OperationalFineIncident::STATUS_APPROVED, OperationalFineIncident::STATUS_APPLIED, OperationalFineIncident::STATUS_REJECTED, OperationalFineIncident::STATUS_REVERSED], true)) {
                return $locked;
            }

            $assessed = max(0, (int) ($locked->configured_fine_minor ?? 0));
            $collected = 0;

            if ($assessed > 0 && $locked->responsible_party === OperationalFineIncident::PARTY_CUSTOMER && $authorizeWalletDebit && $locked->user_id) {
                $wallet = CustomerWallet::where('user_id', $locked->user_id)->lockForUpdate()->first();
                if ($wallet && (int) $wallet->available_minor > 0) {
                    $collected = min($assessed, (int) $wallet->available_minor);
                    $wallet->available_minor -= $collected;
                    $wallet->total_minor = $wallet->available_minor + $wallet->reserved_minor;
                    $wallet->save();

                    CustomerWalletTransaction::create([
                        'wallet_id' => $wallet->id,
                        'user_id' => $locked->user_id,
                        'booking_id' => $locked->booking_id,
                        'type' => CustomerWalletTransaction::TYPE_WALLET_DEBIT,
                        'direction' => CustomerWalletTransaction::DIRECTION_DEBIT,
                        'amount_minor' => $collected,
                        'currency' => $wallet->currency,
                        'balance_available_after_minor' => $wallet->available_minor,
                        'balance_reserved_after_minor' => $wallet->reserved_minor,
                        'balance_total_after_minor' => $wallet->total_minor,
                        'status' => CustomerWalletTransaction::STATUS_COMPLETED,
                        'idempotency_key' => "op_fine_debit:{$locked->id}",
                        'notes' => "Customer No-Show Fine ({$locked->incident_reference})",
                        'created_by_admin_id' => $adminId,
                    ]);
                }
            }

            $outstanding = max(0, $assessed - $collected);

            $locked->forceFill([
                'status' => $collected > 0 || $assessed === 0 ? OperationalFineIncident::STATUS_APPLIED : OperationalFineIncident::STATUS_APPROVED,
                'assessed_minor' => $assessed,
                'collected_minor' => $collected,
                'outstanding_minor' => $outstanding,
                'reviewed_by_admin_id' => $adminId,
                'reviewed_at' => now(),
                'settled_at' => $collected > 0 ? now() : null,
                'admin_notes' => $adminNotes,
            ])->save();

            BookingAuditLog::create([
                'booking_id' => $locked->booking_id,
                'actor_type' => 'admin',
                'actor_id' => $adminId,
                'action' => 'operational_fine_approved',
                'summary' => "Approved {$locked->fine_type} ({$locked->incident_reference}). Assessed: {$locked->currency} " . number_format($assessed / 100, 2) . ", Collected: {$locked->currency} " . number_format($collected / 100, 2),
            ]);

            return $locked->fresh();
        });
    }

    public function rejectIncident(OperationalFineIncident $incident, int $adminId, string $adminNotes): OperationalFineIncident
    {
        return DB::transaction(function () use ($incident, $adminId, $adminNotes) {
            $locked = OperationalFineIncident::whereKey($incident->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, [OperationalFineIncident::STATUS_REPORTED, OperationalFineIncident::STATUS_UNDER_REVIEW], true)) {
                return $locked;
            }

            $locked->forceFill([
                'status' => OperationalFineIncident::STATUS_REJECTED,
                'assessed_minor' => 0,
                'collected_minor' => 0,
                'outstanding_minor' => 0,
                'reviewed_by_admin_id' => $adminId,
                'reviewed_at' => now(),
                'admin_notes' => $adminNotes,
            ])->save();

            return $locked->fresh();
        });
    }
}
