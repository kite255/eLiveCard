<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CheckIn extends Model
{
    /*
    |--------------------------------------------------------------------------
    | Status Constants
    |--------------------------------------------------------------------------
    */
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_DUPLICATE = 'duplicate';
    public const STATUS_BLOCKED = 'blocked';
    public const STATUS_CANCELLED = 'cancelled';

    /*
    |--------------------------------------------------------------------------
    | Check-in Method Constants
    |--------------------------------------------------------------------------
    */
    public const METHOD_QR = 'qr';
    public const METHOD_MANUAL = 'manual';
    public const METHOD_MANUAL_SEARCH = 'manual_search';
    public const METHOD_SERIAL = 'manual_serial';
    public const METHOD_PHONE = 'manual_phone';
    public const METHOD_NAME = 'manual_name';
    public const METHOD_GATE_SCANNER = 'gate_scanner';

    protected $fillable = [
        'event_id',
        'invitee_id',
        'checked_in_by',
        'checkin_method',
        'guests_checked_in',
        'previous_checked_in_count',
        'remaining_guests',
        'status',
        'remarks',
        'checked_in_at',
    ];

    protected $casts = [
        'event_id' => 'integer',
        'invitee_id' => 'integer',
        'checked_in_by' => 'integer',
        'guests_checked_in' => 'integer',
        'previous_checked_in_count' => 'integer',
        'remaining_guests' => 'integer',
        'checked_in_at' => 'datetime',
    ];

    /*
    |--------------------------------------------------------------------------
    | Boot
    |--------------------------------------------------------------------------
    */

    protected static function booted(): void
    {
        static::creating(function (CheckIn $checkIn): void {
            $checkIn->status ??= self::STATUS_SUCCESS;
            $checkIn->checkin_method ??= self::METHOD_QR;
            $checkIn->guests_checked_in ??= 1;
            $checkIn->previous_checked_in_count ??= 0;
            $checkIn->remaining_guests ??= 0;
            $checkIn->checked_in_at ??= now();

            if (auth()->check() && blank($checkIn->checked_in_by)) {
                $checkIn->checked_in_by = auth()->id();
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function invitee(): BelongsTo
    {
        return $this->belongsTo(Invitee::class);
    }

    public function gateOfficerLink(): BelongsTo
    {
        return $this->belongsTo(GateOfficerLink::class, 'gate_officer_link_id');
    }

    public function scannerAttribution(): string
    {
        if ($this->gateOfficerLink) {
            return $this->gateOfficerLink->name;
        }

        return $this->checkedInBy?->name ?? 'Unattributed / shared scanner';
    }

    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by');
    }

    /*
    |--------------------------------------------------------------------------
    | Options
    |--------------------------------------------------------------------------
    */

    public static function statuses(): array
    {
        return [
            self::STATUS_SUCCESS => 'Success',
            self::STATUS_FAILED => 'Failed',
            self::STATUS_DUPLICATE => 'Duplicate',
            self::STATUS_BLOCKED => 'Blocked',
            self::STATUS_CANCELLED => 'Cancelled',
        ];
    }

    public static function methods(): array
    {
        return [
            self::METHOD_QR => 'QR Code',
            self::METHOD_MANUAL => 'Manual',
            self::METHOD_MANUAL_SEARCH => 'Manual Search',
            self::METHOD_SERIAL => 'Serial Number',
            self::METHOD_PHONE => 'Phone Number',
            self::METHOD_NAME => 'Name Search',
            self::METHOD_GATE_SCANNER => 'Gate Scanner',
        ];
    }

    public static function successfulStatuses(): array
    {
        return [
            self::STATUS_SUCCESS,
        ];
    }

    public static function failedStatuses(): array
    {
        return [
            self::STATUS_FAILED,
            self::STATUS_DUPLICATE,
            self::STATUS_BLOCKED,
            self::STATUS_CANCELLED,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Query Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeForEvent(Builder $query, Event|int|null $event): Builder
    {
        $eventId = $event instanceof Event ? $event->id : $event;

        if (! $eventId) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('event_id', $eventId);
    }

    public function scopeSuccessful(Builder $query): Builder
    {
        return $query->whereIn('status', self::successfulStatuses());
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->whereIn('status', self::failedStatuses());
    }

    public function scopeToday(Builder $query): Builder
    {
        return $query->whereDate('checked_in_at', today());
    }

    public function scopeByMethod(Builder $query, ?string $method): Builder
    {
        if (blank($method)) {
            return $query;
        }

        return $query->where('checkin_method', $method);
    }

    public function scopeCheckedInByUser(Builder $query, User|int|null $user): Builder
    {
        $userId = $user instanceof User ? $user->id : $user;

        if (! $userId) {
            return $query;
        }

        return $query->where('checked_in_by', $userId);
    }

    public function scopeVisibleTo(Builder $query, ?User $user = null): Builder
    {
        $user ??= auth()->user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->isEventAdmin()) {
            return $query->whereHas('event', function (Builder $eventQuery) use ($user): void {
                $eventQuery->where('user_id', $user->id);
            });
        }

        if ($user->isCheckInOfficer()) {
            return $query;
        }

        return $query->whereRaw('1 = 0');
    }

    /*
    |--------------------------------------------------------------------------
    | Helper Methods
    |--------------------------------------------------------------------------
    */

    public function isSuccessful(): bool
    {
        return $this->status === self::STATUS_SUCCESS;
    }

    public function isFailed(): bool
    {
        return $this->status === self::STATUS_FAILED;
    }

    public function isDuplicate(): bool
    {
        return $this->status === self::STATUS_DUPLICATE;
    }

    public function isBlocked(): bool
    {
        return $this->status === self::STATUS_BLOCKED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isManualCheckIn(): bool
    {
        return in_array($this->checkin_method, [
            self::METHOD_MANUAL,
            self::METHOD_MANUAL_SEARCH,
            self::METHOD_SERIAL,
            self::METHOD_PHONE,
            self::METHOD_NAME,
        ], true);
    }

    public function isQrCheckIn(): bool
    {
        return $this->checkin_method === self::METHOD_QR;
    }

    public function isGateScannerCheckIn(): bool
    {
        return $this->checkin_method === self::METHOD_GATE_SCANNER;
    }

    public function checkedInByName(): string
    {
        return $this->checkedInBy?->name ?? 'System';
    }

    public function statusLabel(): string
    {
        return self::statuses()[$this->status] ?? str((string) $this->status)
            ->replace('_', ' ')
            ->title()
            ->toString();
    }

    public function methodLabel(): string
    {
        return self::methods()[$this->checkin_method] ?? str((string) $this->checkin_method)
            ->replace('_', ' ')
            ->title()
            ->toString();
    }

    public function guestsLabel(): string
    {
        $guests = max(0, (int) ($this->guests_checked_in ?? 0));

        return $guests . ' guest' . ($guests === 1 ? '' : 's');
    }

    public function remainingGuestsLabel(): string
    {
        $remaining = max(0, (int) ($this->remaining_guests ?? 0));

        return $remaining . ' remaining';
    }

    public function checkedInTimeLabel(): string
    {
        return $this->checked_in_at?->format('d M Y, H:i') ?? 'N/A';
    }

    public function inviteeName(): string
    {
        return $this->invitee?->name ?? 'Unknown invitee';
    }

    public function inviteePhone(): string
    {
        return $this->invitee?->phone ?? '-';
    }

    public function serialNumber(): string
    {
        return $this->invitee?->serial_number ?? '-';
    }
}