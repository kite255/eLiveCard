<?php

namespace App\Models;

use App\Support\EliveMessagePlaceholders;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class Event extends Model
{
    protected $hidden = ['gate_share_token', 'gate_share_token_hash', 'gate_share_token_encrypted'];

    protected $fillable = [
        'user_id',
        'title',
        'invitation_title_en',
        'invitation_title_sw',
        'event_type',
        'event_date',
        'start_time',
        'end_time',
        'venue_name',
        'venue_address',
        'google_maps_link',
        'dress_code',

        // Invitee digital page content
        'cover_image',
        'welcome_message',
        'love_story',
        'love_story_language',
        'love_story_en',
        'love_story_sw',
        'program',
        'organizer_phone',
        'show_cover_image',
        'show_hero_message',
        'cover_image_position',
        'cover_image_horizontal_position',
        'cover_image_fit',
        'hero_layout',
        'hero_text_alignment',
        'show_cover_gradient',
        'cover_gradient_color',
        'cover_gradient_opacity',
        'show_love_story',
        'show_program',
        'show_countdown',
        'show_wishes',
        'show_photo_upload',
        'show_organizer_contact',

        'contact_person_name',
        'contact_person_phone',
        'status',
        'is_public',
        'public_show_contact',
        'public_show_program',
        'public_show_welcome',

        // Secure client RSVP report sharing
        'rsvp_share_token_hash',
        'rsvp_share_token_encrypted',
        'rsvp_share_slug',
        'rsvp_share_short_code_hash',
        'rsvp_share_short_code_encrypted',
        'rsvp_share_enabled',
        'rsvp_share_expires_at',
        'rsvp_share_show_phone',
        'rsvp_share_last_generated_at',

        // Automatic SMS reminder settings
        'auto_sms_reminders_enabled',
        'auto_rsvp_pending_reminder_enabled',
        'rsvp_pending_reminder_time',
        'auto_one_day_reminder_enabled',
        'one_day_reminder_time',
        'auto_event_day_reminder_enabled',
        'event_day_reminder_time',

        'default_whatsapp_template_id',
        'thank_you_mode',
        'auto_thank_you_scope',
        'manual_thank_you_scope',
        'auto_thank_you_time',

        // Optional welcome SMS after successful check-in
        'sms_template_overrides',
        'sms_enabled',
        'invitation_sms_enabled',
        'thank_you_sms_enabled',
        'welcome_sms_enabled',
        'welcome_sms_message',
    ];

    protected $casts = [
        'event_date' => 'date',
        'start_time' => 'datetime:H:i',
        'end_time' => 'datetime:H:i',

        'auto_thank_you_time' => 'datetime:H:i',
        'auto_sms_reminders_enabled' => 'boolean',
        'auto_rsvp_pending_reminder_enabled' => 'boolean',
        'rsvp_pending_reminder_time' => 'datetime:H:i',
        'auto_one_day_reminder_enabled' => 'boolean',
        'one_day_reminder_time' => 'datetime:H:i',
        'auto_event_day_reminder_enabled' => 'boolean',
        'event_day_reminder_time' => 'datetime:H:i',
        'sms_template_overrides' => 'array',
        'sms_enabled' => 'boolean',
        'invitation_sms_enabled' => 'boolean',
        'thank_you_sms_enabled' => 'boolean',
        'welcome_sms_enabled' => 'boolean',
        'is_public' => 'boolean',
        'public_show_contact' => 'boolean',
        'public_show_program' => 'boolean',
        'public_show_welcome' => 'boolean',

        // Secure client RSVP report sharing
        'rsvp_share_enabled' => 'boolean',
        'rsvp_share_expires_at' => 'datetime',
        'rsvp_share_show_phone' => 'boolean',
        'rsvp_share_last_generated_at' => 'datetime',

        // Invitee digital page toggles
        'show_cover_image' => 'boolean',
        'show_hero_message' => 'boolean',
        'show_cover_gradient' => 'boolean',
        'cover_gradient_opacity' => 'integer',
        'show_love_story' => 'boolean',
        'show_program' => 'boolean',
        'show_countdown' => 'boolean',
        'show_wishes' => 'boolean',
        'show_photo_upload' => 'boolean',
        'show_organizer_contact' => 'boolean',
    ];

    public const STATUS_DRAFT = 'draft';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    /** Display-only status. It is calculated and is not stored in the database. */
    public const STATUS_UPCOMING = 'upcoming';

    public const TYPE_WEDDING = 'wedding';
    public const TYPE_SEND_OFF = 'send_off';
    public const TYPE_KITCHEN_PARTY = 'kitchen_party';
    public const TYPE_ENGAGEMENT = 'engagement';
    public const TYPE_BIRTHDAY = 'birthday';
    public const TYPE_GRADUATION = 'graduation';
    public const TYPE_ANNIVERSARY = 'anniversary';
    public const TYPE_BABY_SHOWER = 'baby_shower';
    public const TYPE_RELIGIOUS_CELEBRATION = 'religious_celebration';
    public const TYPE_PRIVATE_FAMILY_EVENT = 'private_family_event';
    public const TYPE_CUSTOM = 'custom';

    public const LANGUAGE_ENGLISH = 'en';
    public const LANGUAGE_SWAHILI = 'sw';

    public static function statuses(): array
    {
        return [
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_CANCELLED => 'Cancelled',
        ];
    }

    public static function eventTypes(): array
    {
        return [
            self::TYPE_WEDDING => 'Wedding',
            self::TYPE_SEND_OFF => 'Send-off',
            self::TYPE_KITCHEN_PARTY => 'Kitchen Party',
            self::TYPE_ENGAGEMENT => 'Engagement',
            self::TYPE_BIRTHDAY => 'Birthday',
            self::TYPE_GRADUATION => 'Graduation',
            self::TYPE_ANNIVERSARY => 'Anniversary',
            self::TYPE_BABY_SHOWER => 'Baby Shower',
            self::TYPE_RELIGIOUS_CELEBRATION => 'Religious Celebration',
            self::TYPE_PRIVATE_FAMILY_EVENT => 'Private Family Event',
            self::TYPE_CUSTOM => 'Custom',
        ];
    }

    public static function eventAssignmentRoles(): array
    {
        return [
            User::ROLE_EVENT_ADMIN => 'Event Manager',
            User::ROLE_CHECK_IN_OFFICER => 'Check-in Officer',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    protected static function booted(): void
    {
        static::saving(function (Event $event): void {
            // Filament/Livewire can submit null for a cleared toggle. The database
            // requires a boolean, and an explicitly cleared toggle means disabled.
            foreach (['show_hero_message', 'show_cover_gradient'] as $field) {
                if (array_key_exists($field, $event->getAttributes()) && $event->getAttribute($field) === null) {
                    $event->setAttribute($field, false);
                }
            }

            // Do not replace an omitted setting on a partial update or hidden form field.
            if (array_key_exists('cover_image_position', $event->getAttributes())
                && $event->getAttribute('cover_image_position') === null) {
                $event->setAttribute('cover_image_position', 'center');
            }
            foreach ([
                'cover_image_horizontal_position' => $event->effectiveCoverImageHorizontalPosition(),
                'cover_image_fit' => $event->effectiveCoverImageFit(),
                'hero_layout' => $event->effectiveHeroLayout(),
                'hero_text_alignment' => $event->effectiveHeroTextAlignmentSetting(),
            ] as $field => $value) {
                if (array_key_exists($field, $event->getAttributes())) {
                    $event->setAttribute($field, $value);
                }
            }
            if (array_key_exists('cover_gradient_opacity', $event->getAttributes())
                && $event->getAttribute('cover_gradient_opacity') === null) {
                $event->setAttribute('cover_gradient_opacity', self::DEFAULT_COVER_GRADIENT_OPACITY);
            }
        });


        static::deleting(function (Event $event): void {
            if ($reason = $event->scheduledSmsDeletionBlockReason()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['event' => $reason]);
            }
        });
    }

    public function scheduledSmsDeletionBlockReason(): ?string
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('event_card_orders')
            && \App\Models\EventCardOrder::query()->where('event_id', $this->getKey())->exists()) {
            return 'This event has a card order and billing history. Keep the event and use its Completed or Cancelled status instead.';
        }

        // History remains protected even if sending is disabled.
        if (! \Illuminate\Support\Facades\Schema::hasTable('scheduled_event_sms')) {
            return null;
        }

        $schedules = $this->scheduledSmsCampaigns();
        if ((clone $schedules)->whereIn('status', ['processing', 'review_required'])->exists()) {
            return 'This event has processing or unresolved SMS campaigns. Review them in Message Center before requesting deletion.';
        }
        if ((clone $schedules)->where('status', 'scheduled')->exists()) {
            return 'This event has pending SMS campaigns. Cancel them in Message Center. Campaign history must still be retained.';
        }
        if ($schedules->exists()) {
            return 'This event has scheduled SMS history that must be retained. Keep the event and use its Completed or Cancelled status instead.';
        }

        return null;
    }

    public function scheduledSmsCampaigns(): HasMany
    {
        return $this->hasMany(ScheduledEventSms::class, 'event_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cardTypes(): HasMany
    {
        return $this->hasMany(CardType::class);
    }

    public function invitees(): HasMany
    {
        return $this->hasMany(Invitee::class);
    }

    public function inviteeUploads(): HasMany
    {
        return $this->hasMany(InviteeUpload::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(
            AuditLog::class,
            'event_id'
        );
    }

    public function recentAuditLogs(): HasMany
    {
        return $this->auditLogs()
            ->where(
                'created_at',
                '>=',
                now()->subDays(7)
            );
    }

    public function systemAuditLogs(): HasMany
    {
        return $this->auditLogs()
            ->whereNull('user_id');
    }

    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_user')
            ->withPivot([
                'role',
                'is_active',
            ])
            ->withTimestamps();
    }

    public function activeAssignedUsers(): BelongsToMany
    {
        return $this->assignedUsers()
            ->where('event_user.is_active', true);
    }

    public function checkInOfficers(): BelongsToMany
    {
        return $this->assignedUsers()
            ->where('event_user.role', User::ROLE_CHECK_IN_OFFICER)
            ->where('event_user.is_active', true);
    }

    public function eventAdmins(): BelongsToMany
    {
        return $this->assignedUsers()
            ->where('event_user.role', User::ROLE_EVENT_ADMIN)
            ->where('event_user.is_active', true);
    }

    public function cardTemplates(): HasMany
    {
        return $this->hasMany(CardTemplate::class);
    }

    public function contributionCampaigns(): HasMany
    {
        return $this->hasMany(ContributionCampaign::class);
    }

    public function contributionRecipients(): HasMany
    {
        return $this->hasMany(ContributionRecipient::class);
    }

    public function activeCardTemplates(): HasMany
    {
        return $this->hasMany(CardTemplate::class)
            ->where('status', CardTemplate::STATUS_ACTIVE);
    }

    public function generatedCards(): HasMany
    {
        return $this->hasMany(GeneratedCard::class);
    }

    public function checkIns(): HasMany
    {
        return $this->hasMany(CheckIn::class);
    }

    public function smsLogs(): HasMany
    {
        return $this->hasMany(SmsLog::class);
    }

    public function smsTemplates(): HasMany
    {
        return $this->hasMany(SmsTemplate::class);
    }

    public function messageTemplates(): HasMany
    {
        return $this->hasMany(MessageTemplate::class);
    }

    public function messageLogs(): HasMany
    {
        return $this->hasMany(MessageLog::class);
    }

    public function smsMessageLogs(): HasMany
    {
        return $this->hasMany(MessageLog::class)
            ->where('channel', 'sms');
    }

    public function whatsappMessageLogs(): HasMany
    {
        return $this->hasMany(MessageLog::class)
            ->where('channel', 'whatsapp');
    }

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    /**
     * Events happening right now.
     *
     * A stored "active" event is only displayed as Active when the current
     * date and time fall between its start and end boundaries.
     */
    public function scopeActive(Builder $query): Builder
    {
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $currentTime = now()->format('H:i:s');

        return $query
            ->where('status', self::STATUS_ACTIVE)
            ->where(function (Builder $query) use ($today, $yesterday, $currentTime): void {
                $query
                    ->where(function (Builder $query) use ($today, $currentTime): void {
                        $query
                            ->whereDate('event_date', $today)
                            ->where(function (Builder $query) use ($currentTime): void {
                                $query->whereNull('start_time')
                                    ->orWhereTime('start_time', '<=', $currentTime);
                            })
                            ->where(function (Builder $query) use ($currentTime): void {
                                $query->whereNull('end_time')
                                    ->orWhereTime('end_time', '>=', $currentTime)
                                    ->orWhereColumn('end_time', '<=', 'start_time');
                            });
                    })
                    ->orWhere(function (Builder $query) use ($yesterday, $currentTime): void {
                        $query
                            ->whereDate('event_date', $yesterday)
                            ->whereNotNull('start_time')
                            ->whereNotNull('end_time')
                            ->whereColumn('end_time', '<=', 'start_time')
                            ->whereTime('end_time', '>=', $currentTime);
                    });
            });
    }

    /**
     * Events activated by an administrator but whose start time has not arrived.
     */
    public function scopeUpcoming(Builder $query): Builder
    {
        $today = now()->toDateString();
        $currentTime = now()->format('H:i:s');

        return $query
            ->where('status', self::STATUS_ACTIVE)
            ->where(function (Builder $query) use ($today, $currentTime): void {
                $query
                    ->whereDate('event_date', '>', $today)
                    ->orWhere(function (Builder $query) use ($today, $currentTime): void {
                        $query
                            ->whereDate('event_date', $today)
                            ->whereNotNull('start_time')
                            ->whereTime('start_time', '>', $currentTime);
                    });
            });
    }

    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    /**
     * Events explicitly completed or active events whose end boundary passed.
     */
    public function scopeCompleted(Builder $query): Builder
    {
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();
        $currentTime = now()->format('H:i:s');

        return $query->where(function (Builder $query) use ($today, $yesterday, $currentTime): void {
            $query
                ->where('status', self::STATUS_COMPLETED)
                ->orWhere(function (Builder $query) use ($today, $yesterday, $currentTime): void {
                    $query
                        ->where('status', self::STATUS_ACTIVE)
                        ->where(function (Builder $query) use ($today, $yesterday, $currentTime): void {
                            $query
                                ->whereDate('event_date', '<', $yesterday)
                                ->orWhere(function (Builder $query) use ($yesterday, $currentTime): void {
                                    $query
                                        ->whereDate('event_date', $yesterday)
                                        ->where(function (Builder $query) use ($currentTime): void {
                                            $query
                                                ->whereNull('start_time')
                                                ->orWhereNull('end_time')
                                                ->orWhereColumn('end_time', '>', 'start_time')
                                                ->orWhereTime('end_time', '<', $currentTime);
                                        });
                                })
                                ->orWhere(function (Builder $query) use ($today, $currentTime): void {
                                    $query
                                        ->whereDate('event_date', $today)
                                        ->whereNotNull('end_time')
                                        ->where(function (Builder $query) use ($currentTime): void {
                                            $query
                                                ->whereNull('start_time')
                                                ->orWhereColumn('end_time', '>', 'start_time');
                                        })
                                        ->whereTime('end_time', '<', $currentTime);
                                });
                        });
                });
        });
    }

    public function scopeCancelled(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_CANCELLED);
    }

    /**
     * Apply any calculated display-status filter consistently.
     */
    public function scopeWithDisplayStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            self::STATUS_ACTIVE => $query->active(),
            self::STATUS_UPCOMING => $query->upcoming(),
            self::STATUS_COMPLETED => $query->completed(),
            self::STATUS_DRAFT => $query->draft(),
            self::STATUS_CANCELLED => $query->cancelled(),
            default => $query,
        };
    }

    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('is_public', true)
            ->whereNotIn('status', [
                self::STATUS_DRAFT,
                self::STATUS_CANCELLED,
            ]);
    }

    public function scopeUpcomingPublic(Builder $query): Builder
    {
        return $query
            ->publiclyVisible()
            ->upcoming()
            ->orderBy('event_date')
            ->orderBy('start_time');
    }

    public function scopeActivePublic(Builder $query): Builder
    {
        return $query
            ->publiclyVisible()
            ->active()
            ->orderBy('event_date')
            ->orderBy('start_time');
    }

    public function scopePastPublic(Builder $query): Builder
    {
        return $query
            ->publiclyVisible()
            ->completed()
            ->orderByDesc('event_date')
            ->orderByDesc('end_time')
            ->orderByDesc('start_time');
    }

    public function scopeAutomaticSmsEnabled(Builder $query): Builder
    {
        return $query->where(
            'auto_sms_reminders_enabled',
            true
        );
    }

    public function scopeWelcomeSmsEnabled(Builder $query): Builder
    {
        return $query->where(
            'welcome_sms_enabled',
            true
        );
    }

    public function scopeOwnedBy(Builder $query, User|int|null $user): Builder
    {
        $userId = $user instanceof User ? $user->id : $user;

        if (! $userId) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('user_id', $userId);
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
            return $query->where(function (Builder $query) use ($user): void {
                $query
                    ->where('user_id', $user->id)
                    ->orWhereHas('assignedUsers', function (Builder $assignmentQuery) use ($user): void {
                        $assignmentQuery
                            ->where('users.id', $user->id)
                            ->where('event_user.is_active', true)
                            ->where('event_user.role', User::ROLE_EVENT_ADMIN);
                    });
            });
        }

        if ($user->isCheckInOfficer()) {
            return $query->whereHas(
                'assignedUsers',
                function (Builder $assignmentQuery) use ($user): void {
                    $assignmentQuery
                        ->where('users.id', $user->id)
                        ->where('event_user.is_active', true)
                        ->where('event_user.role', User::ROLE_CHECK_IN_OFFICER);
                }
            );
        }

        return $query->whereRaw('1 = 0');
    }

    public function scopeCheckInVisibleTo(Builder $query, ?User $user = null): Builder
    {
        $user ??= auth()->user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        return $query->where(function ($query) use ($user): void {
            $query
                ->where('user_id', $user->id)
                ->orWhereHas('assignedUsers', function ($query) use ($user): void {
                    $query
                        ->where('users.id', $user->id)
                        ->where('event_user.is_active', true)
                        ->whereIn('event_user.role', [
                            'event_admin',
                            'check_in_officer',
                        ]);
                });
        });
    }

    public function isAssignedTo(User|int|null $user, ?string $role = null): bool
    {
        $userId = $user instanceof User ? $user->getKey() : $user;

        if (! $userId) {
            return false;
        }

        $query = $this->assignedUsers()
            ->where('users.id', $userId)
            ->where('event_user.is_active', true);

        if (filled($role)) {
            $query->where('event_user.role', $role);
        }

        return $query->exists();
    }

    public function canBeManagedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($this->user_id === $user->id) {
            return true;
        }

        return $this->isAssignedTo($user, User::ROLE_EVENT_ADMIN);
    }

    public function canViewAuditLogsBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if (! $this->canBeManagedBy($user)) {
            return false;
        }

        return method_exists($user, 'canViewReports')
            ? (bool) $user->canViewReports()
            : true;
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if ($field === 'gate_share_token' && strlen((string) $value) === 22) {
            return static::query()->where('gate_share_token_hash', hash('sha256', (string) $value))->first();
        }

        if ($field === 'gate_officer_token') {
            $link = GateOfficerLink::query()
                ->where('token_hash', hash('sha256', (string) $value))
                ->whereNull('revoked_at')->first();

            if (! $link) {
                return null;
            }

            request()->attributes->set('gate_officer_link', $link);

            return $link->event;
        }

        return parent::resolveRouteBinding($value, $field);
    }

    public static function newScannerToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
    }

    public function gateShareToken(): ?string
    {
        return $this->gate_share_token_encrypted
            ? \Illuminate\Support\Facades\Crypt::decryptString($this->gate_share_token_encrypted)
            : $this->gate_share_token;
    }

    public function gateShareUrl(): ?string
    {
        $token = $this->gateShareToken();
        return $token ? route('gate.share.show', ['event' => $token]) : null;
    }

    public function enableGateShare(): void
    {
        $token = static::newScannerToken();
        static::query()->whereKey($this->getKey())
            ->whereNull('gate_share_token')->whereNull('gate_share_token_hash')
            ->update([
                'gate_share_token_hash' => hash('sha256', $token),
                'gate_share_token_encrypted' => \Illuminate\Support\Facades\Crypt::encryptString($token),
            ]);

        $this->refresh();
    }

    public function disableGateShare(): void
    {
        static::query()->whereKey($this->getKey())->update([
            'gate_share_token' => null, 'gate_share_token_hash' => null, 'gate_share_token_encrypted' => null,
        ]);
        $this->refresh();
    }

    public function canBeCheckedInBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($this->user_id === $user->id) {
            return true;
        }

        return $this->assignedUsers()
            ->where('users.id', $user->id)
            ->where('event_user.is_active', true)
            ->whereIn('event_user.role', [
                User::ROLE_EVENT_ADMIN,
                User::ROLE_CHECK_IN_OFFICER,
            ])
            ->exists();
    }

    /*
    |--------------------------------------------------------------------------
    | Status Helpers
    |--------------------------------------------------------------------------
    */

    public function getStartsAtAttribute(): ?Carbon
    {
        if (! $this->event_date) {
            return null;
        }

        $startsAt = $this->event_date->copy()->startOfDay();

        if ($this->start_time) {
            $startsAt->setTime(
                $this->start_time->hour,
                $this->start_time->minute,
                $this->start_time->second
            );
        }

        return $startsAt;
    }

    public function getEndsAtAttribute(): ?Carbon
    {
        if (! $this->event_date) {
            return null;
        }

        $endsAt = $this->event_date->copy()->endOfDay();

        if ($this->end_time) {
            $endsAt->setTime(
                $this->end_time->hour,
                $this->end_time->minute,
                $this->end_time->second
            );

            // An event starting in the evening and ending at midnight (or
            // earlier on the clock) ends the following calendar day.
            if ($this->start_time && $endsAt->lessThanOrEqualTo($this->starts_at)) {
                $endsAt->addDay();
            }
        }

        return $endsAt;
    }

    public function getDisplayStatusAttribute(): string
    {
        if ($this->status === self::STATUS_CANCELLED) {
            return self::STATUS_CANCELLED;
        }

        if ($this->status === self::STATUS_DRAFT) {
            return self::STATUS_DRAFT;
        }

        if ($this->status === self::STATUS_COMPLETED) {
            return self::STATUS_COMPLETED;
        }

        if (! $this->starts_at || ! $this->ends_at) {
            return $this->status ?: self::STATUS_DRAFT;
        }

        $now = now();

        if ($now->greaterThan($this->ends_at)) {
            return self::STATUS_COMPLETED;
        }

        if ($now->betweenIncluded($this->starts_at, $this->ends_at)) {
            return self::STATUS_ACTIVE;
        }

        return self::STATUS_UPCOMING;
    }

    public function getDisplayStatusLabelAttribute(): string
    {
        return match ($this->display_status) {
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_CANCELLED => 'Cancelled',
            self::STATUS_UPCOMING => 'Upcoming',
            default => ucfirst(str_replace('_', ' ', (string) $this->display_status)),
        };
    }

    public function getDisplayStatusClassesAttribute(): string
    {
        return match ($this->display_status) {
            self::STATUS_ACTIVE =>
                'border border-emerald-200 bg-emerald-50 text-emerald-700',

            self::STATUS_UPCOMING =>
                'border border-orange-200 bg-orange-50 text-orange-700',

            self::STATUS_COMPLETED =>
                'border border-blue-200 bg-blue-50 text-blue-700',

            self::STATUS_DRAFT =>
                'border border-slate-200 bg-slate-100 text-slate-600',

            self::STATUS_CANCELLED =>
                'border border-red-200 bg-red-50 text-red-700',

            default =>
                'border border-slate-200 bg-slate-50 text-slate-600',
        };
    }

    public function getDisplayStatusDotClassesAttribute(): string
    {
        return match ($this->display_status) {
            self::STATUS_ACTIVE => 'bg-emerald-500',
            self::STATUS_UPCOMING => 'bg-[#FD9618]',
            self::STATUS_COMPLETED => 'bg-[#213B73]',
            self::STATUS_DRAFT => 'bg-slate-400',
            self::STATUS_CANCELLED => 'bg-red-500',
            default => 'bg-slate-400',
        };
    }

    public function getDisplayStatusIconAttribute(): string
    {
        return match ($this->display_status) {
            self::STATUS_ACTIVE => 'heroicon-o-bolt',
            self::STATUS_UPCOMING => 'heroicon-o-clock',
            self::STATUS_COMPLETED => 'heroicon-o-check-circle',
            self::STATUS_DRAFT => 'heroicon-o-pencil-square',
            self::STATUS_CANCELLED => 'heroicon-o-x-circle',
            default => 'heroicon-o-information-circle',
        };
    }

    public function isDraft(): bool
    {
        return $this->display_status === self::STATUS_DRAFT;
    }

    public function isActive(): bool
    {
        return $this->display_status === self::STATUS_ACTIVE;
    }

    public function isCompleted(): bool
    {
        return $this->display_status === self::STATUS_COMPLETED;
    }

    public function isCancelled(): bool
    {
        return $this->display_status === self::STATUS_CANCELLED;
    }

    public function isPublic(): bool
    {
        return (bool) $this->is_public;
    }

    public function canBeShownPublicly(): bool
    {
        return $this->isPublic()
            && ! $this->isDraft()
            && ! $this->isCancelled();
    }

    public function isUpcoming(): bool
    {
        return $this->display_status === self::STATUS_UPCOMING;
    }

    public function isPast(): bool
    {
        return $this->display_status === self::STATUS_COMPLETED;
    }

    public function isHappeningNow(): bool
    {
        return $this->display_status === self::STATUS_ACTIVE;
    }

    public function getPublicStatusLabelAttribute(): string
    {
        return match ($this->display_status) {
            self::STATUS_ACTIVE => 'Happening Now',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_CANCELLED => 'Cancelled',
            self::STATUS_UPCOMING => $this->event_date?->isToday() ? 'Today' : 'Upcoming',
            default => 'Upcoming',
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Secure Client RSVP Report Sharing
    |--------------------------------------------------------------------------
    */

    public function hasValidRsvpShareLink(): bool
    {
        if (! (bool) $this->rsvp_share_enabled) {
            return false;
        }

        $hasShortLink = filled($this->rsvp_share_slug)
            && filled($this->rsvp_share_short_code_hash)
            && filled($this->rsvp_share_short_code_encrypted);

        $hasLegacyLongLink = filled($this->rsvp_share_token_hash)
            && filled($this->rsvp_share_token_encrypted);

        if (! $hasShortLink && ! $hasLegacyLongLink) {
            return false;
        }

        return ! $this->rsvpShareHasExpired();
    }

    public function generateRsvpShareLink(
        ?Carbon $expiresAt = null,
        ?bool $showPhone = null
    ): string {
        $plainToken = Str::random(64);
        $plainShortCode = $this->generateUniqueRsvpShareShortCode();
        $slug = $this->makeRsvpShareSlug();

        $this->forceFill([
            'rsvp_share_token_hash' => hash('sha256', $plainToken),
            'rsvp_share_token_encrypted' => Crypt::encryptString($plainToken),
            'rsvp_share_slug' => $slug,
            'rsvp_share_short_code_hash' => hash('sha256', $plainShortCode),
            'rsvp_share_short_code_encrypted' => Crypt::encryptString($plainShortCode),
            'rsvp_share_enabled' => true,
            'rsvp_share_expires_at' => $expiresAt,
            'rsvp_share_show_phone' => $showPhone
                ?? ($this->rsvp_share_url ? (bool) $this->rsvp_share_show_phone : true),
            'rsvp_share_last_generated_at' => now(),
        ])->save();

        return route('public.rsvp-report.short', [
            'share' => $slug . '-' . $plainShortCode,
        ]);
    }

    public function getRsvpShareUrlAttribute(): ?string
    {
        if (! $this->hasValidRsvpShareLink()) {
            return null;
        }

        $shortUrl = $this->getShortRsvpShareUrl();

        if ($shortUrl) {
            return $shortUrl;
        }

        return $this->getLegacyLongRsvpShareUrl();
    }

    public function ensureRsvpShareLink(
        ?Carbon $expiresAt = null,
        ?bool $showPhone = null
    ): string {
        $existingUrl = $this->rsvp_share_url;

        if ($existingUrl) {
            $changes = [];

            if ($showPhone !== null) {
                $changes['rsvp_share_show_phone'] = $showPhone;
            }

            if ($expiresAt !== null) {
                $changes['rsvp_share_expires_at'] = $expiresAt;
            }

            if ($changes !== []) {
                $this->forceFill($changes)->save();
            }

            return $existingUrl;
        }

        return $this->generateRsvpShareLink(
            $expiresAt,
            $showPhone
        );
    }

    public function disableRsvpShareLink(): void
    {
        $this->forceFill([
            'rsvp_share_enabled' => false,
        ])->save();
    }

    public function revokeRsvpShareLink(): void
    {
        $this->forceFill([
            'rsvp_share_token_hash' => null,
            'rsvp_share_token_encrypted' => null,
            'rsvp_share_slug' => null,
            'rsvp_share_short_code_hash' => null,
            'rsvp_share_short_code_encrypted' => null,
            'rsvp_share_enabled' => false,
            'rsvp_share_expires_at' => null,
            'rsvp_share_show_phone' => false,
            'rsvp_share_last_generated_at' => null,
        ])->save();
    }

    public function rsvpShareHasExpired(): bool
    {
        return (bool) (
            $this->rsvp_share_expires_at
            && $this->rsvp_share_expires_at->isPast()
        );
    }

    private function makeRsvpShareSlug(): string
    {
        $slug = Str::slug((string) $this->title);

        if (! filled($slug)) {
            $slug = 'event';
        }

        return Str::limit($slug, 80, '');
    }

    private function generateUniqueRsvpShareShortCode(): string
    {
        do {
            $plainShortCode = Str::random(10);
            $hash = hash('sha256', $plainShortCode);
        } while (
            self::query()
                ->where('rsvp_share_short_code_hash', $hash)
                ->exists()
        );

        return $plainShortCode;
    }

    private function getShortRsvpShareUrl(): ?string
    {
        if (
            ! filled($this->rsvp_share_slug)
            || ! filled($this->rsvp_share_short_code_encrypted)
        ) {
            return null;
        }

        try {
            $plainShortCode = Crypt::decryptString(
                (string) $this->rsvp_share_short_code_encrypted
            );
        } catch (Throwable) {
            return null;
        }

        if (! filled($plainShortCode)) {
            return null;
        }

        return route('public.rsvp-report.short', [
            'share' => $this->rsvp_share_slug . '-' . $plainShortCode,
        ]);
    }

    private function getLegacyLongRsvpShareUrl(): ?string
    {
        if (! filled($this->rsvp_share_token_encrypted)) {
            return null;
        }

        try {
            $plainToken = Crypt::decryptString(
                (string) $this->rsvp_share_token_encrypted
            );
        } catch (Throwable) {
            return null;
        }

        if (! filled($plainToken)) {
            return null;
        }

        return route('public.rsvp-report', [
            'token' => $plainToken,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Automatic SMS Reminder Helpers
    |--------------------------------------------------------------------------
    */

    public function hasAutomaticSmsRemindersEnabled(): bool
    {
        return $this->sms_enabled !== false && (bool) $this->auto_sms_reminders_enabled;
    }

    public function canAutoSendRsvpPendingReminder(): bool
    {
        return $this->hasAutomaticSmsRemindersEnabled()
            && (bool) $this->auto_rsvp_pending_reminder_enabled;
    }

    public function canAutoSendOneDayReminder(): bool
    {
        return $this->hasAutomaticSmsRemindersEnabled()
            && (bool) $this->auto_one_day_reminder_enabled;
    }

    public function canAutoSendEventDayReminder(): bool
    {
        return $this->hasAutomaticSmsRemindersEnabled()
            && (bool) $this->auto_event_day_reminder_enabled;
    }

    public function getEffectiveRsvpPendingReminderTimeAttribute(): string
    {
        return $this->rsvp_pending_reminder_time?->format('H:i') ?? '09:00';
    }

    public function getEffectiveOneDayReminderTimeAttribute(): string
    {
        return $this->one_day_reminder_time?->format('H:i') ?? '10:00';
    }

    public function getEffectiveEventDayReminderTimeAttribute(): string
    {
        return $this->event_day_reminder_time?->format('H:i') ?? '06:00';
    }

    public function isRsvpPendingReminderDue(?string $currentTime = null): bool
    {
        return $this->canAutoSendRsvpPendingReminder()
            && $this->effective_rsvp_pending_reminder_time === ($currentTime ?? now()->format('H:i'));
    }

    public function isOneDayReminderDue(?string $currentTime = null): bool
    {
        return $this->canAutoSendOneDayReminder()
            && $this->effective_one_day_reminder_time === ($currentTime ?? now()->format('H:i'));
    }

    public function isEventDayReminderDue(?string $currentTime = null): bool
    {
        return $this->canAutoSendEventDayReminder()
            && $this->effective_event_day_reminder_time === ($currentTime ?? now()->format('H:i'));
    }

    /*
    |--------------------------------------------------------------------------
    | Welcome SMS Helpers
    |--------------------------------------------------------------------------
    */

    public function allowsSms(string $type): bool
    {
        if ($this->sms_enabled === false) {
            return false;
        }

        return match ($type) {
            'invitation', 'invitation_card' => $this->invitation_sms_enabled !== false,
            'welcome_sms', 'welcome_checkin' => (bool) $this->welcome_sms_enabled,
            'thank_you', 'thank_you_sms' => $this->thank_you_sms_enabled !== false,
            default => true,
        };
    }

    public function hasWelcomeSmsEnabled(): bool
    {
        return $this->allowsSms('welcome_sms');
    }

    public function getEffectiveWelcomeSmsMessageAttribute(): string
    {
        return \App\Support\DefaultSmsTemplates::resolve('welcome_checkin', (int) $this->id);
    }

    public function renderWelcomeSms(Invitee $invitee): string
    {
        $invitee->loadMissing(['event', 'cardType']);

        return EliveMessagePlaceholders::render(
            $this->effective_welcome_sms_message,
            $invitee
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Invitee Digital Page Helpers
    |--------------------------------------------------------------------------
    */

    public const DEFAULT_COVER_GRADIENT_COLOR = '#0C172C';
    public const DEFAULT_COVER_GRADIENT_OPACITY = 94;

    public function effectiveCoverGradientOpacity(): int
    {
        return max(40, min(100, (int) ($this->cover_gradient_opacity ?? self::DEFAULT_COVER_GRADIENT_OPACITY)));
    }

    public function coverGradientAlphaStops(): array
    {
        $scale = $this->effectiveCoverGradientOpacity() / self::DEFAULT_COVER_GRADIENT_OPACITY;

        return [
            round(0.10 * $scale, 4),
            round(0.56 * $scale, 4),
            round(0.94 * $scale, 4),
        ];
    }

    public function shouldShowCoverGradient(): bool
    {
        return (bool) ($this->show_cover_gradient ?? true);
    }

    public static function normalizeCoverGradientColor(mixed $color): string
    {
        if (! is_string($color) || ! preg_match('/^#[0-9a-fA-F]{6}$/D', $color)) {
            return self::DEFAULT_COVER_GRADIENT_COLOR;
        }

        // Darken bright custom colors while retaining their hue for white overlay text.
        $rgb = array_map('hexdec', str_split(substr($color, 1), 2));
        $max = max($rgb);
        if ($max > 112) {
            $rgb = array_map(fn ($value) => (int) round($value * 112 / $max), $rgb);
        }

        return strtoupper(sprintf('#%02x%02x%02x', ...$rgb));
    }

    public function effectiveCoverGradientColor(): string
    {
        return self::normalizeCoverGradientColor($this->cover_gradient_color);
    }

    public function shouldShowHeroMessage(): bool
    {
        return (bool) ($this->show_hero_message ?? true);
    }

    public static function coverImagePositions(): array
    {
        return ['top' => 'Top', 'center' => 'Centre', 'bottom' => 'Bottom'];
    }

    public function effectiveCoverImagePosition(): string
    {
        $position = $this->cover_image_position;

        return is_string($position) && array_key_exists($position, self::coverImagePositions())
            ? $position
            : 'center';
    }

    public static function coverImageHorizontalPositions(): array
    {
        return ['left' => 'Left', 'center' => 'Centre', 'right' => 'Right'];
    }

    public function invitationTitle(string $language = 'en'): string
    {
        $localized = $language === 'sw' ? $this->invitation_title_sw : $this->invitation_title_en;

        return trim((string) $localized) !== '' ? trim((string) $localized) : (string) $this->title;
    }

    public static function heroLayouts(): array
    {
        return ['modern' => 'Modern Split', 'classic' => 'Classic Overlay', 'minimal' => 'Minimal Cover'];
    }

    public static function heroTextAlignments(): array
    {
        return ['auto' => 'Layout default', 'left' => 'Left', 'center' => 'Center', 'right' => 'Right'];
    }

    public function effectiveHeroLayout(): string
    {
        return is_string($this->hero_layout) && array_key_exists($this->hero_layout, self::heroLayouts())
            ? $this->hero_layout : 'modern';
    }

    public function effectiveHeroTextAlignmentSetting(): string
    {
        return is_string($this->hero_text_alignment) && array_key_exists($this->hero_text_alignment, self::heroTextAlignments())
            ? $this->hero_text_alignment : 'auto';
    }

    public function effectiveHeroTextAlignment(): string
    {
        $alignment = $this->effectiveHeroTextAlignmentSetting();

        return $alignment === 'auto' ? ($this->effectiveHeroLayout() === 'classic' ? 'left' : 'center') : $alignment;
    }

    public static function coverImageFits(): array
    {
        return ['cover' => 'Fill banner', 'contain' => 'Fit entire image', 'original' => 'Original aspect ratio'];
    }

    public function effectiveCoverImageHorizontalPosition(): string
    {
        $position = $this->cover_image_horizontal_position;

        return is_string($position) && array_key_exists($position, self::coverImageHorizontalPositions())
            ? $position
            : 'center';
    }

    public function effectiveCoverImageFit(): string
    {
        $fit = $this->cover_image_fit;

        return is_string($fit) && array_key_exists($fit, self::coverImageFits())
            ? $fit
            : 'cover';
    }

    public function effectiveCoverImageObjectPosition(): string
    {
        return $this->effectiveCoverImageHorizontalPosition().' '.$this->effectiveCoverImagePosition();
    }

    public function shouldShowCoverImage(): bool
    {
        return (bool) ($this->show_cover_image ?? true);
    }

    public function shouldShowLoveStory(): bool
    {
        return (bool) ($this->show_love_story ?? false)
            && (
                filled($this->love_story_en)
                || filled($this->love_story_sw)
                || filled($this->love_story)
            );
    }

    public static function loveStoryLanguages(): array
    {
        return [
            self::LANGUAGE_ENGLISH => 'English',
            self::LANGUAGE_SWAHILI => 'Kiswahili',
        ];
    }

    public function getDefaultLoveStoryLanguageAttribute(): string
    {
        return in_array(
            $this->love_story_language,
            [
                self::LANGUAGE_ENGLISH,
                self::LANGUAGE_SWAHILI,
            ],
            true
        )
            ? $this->love_story_language
            : self::LANGUAGE_ENGLISH;
    }

    public function loveStoryForLanguage(?string $language = null): ?string
    {
        $language = in_array(
            $language,
            [
                self::LANGUAGE_ENGLISH,
                self::LANGUAGE_SWAHILI,
            ],
            true
        )
            ? $language
            : $this->default_love_story_language;

        if ($language === self::LANGUAGE_SWAHILI) {
            return $this->love_story_sw
                ?: $this->love_story
                ?: $this->love_story_en;
        }

        return $this->love_story_en
            ?: $this->love_story
            ?: $this->love_story_sw;
    }

    public function getSelectedLoveStoryAttribute(): ?string
    {
        return $this->loveStoryForLanguage(
            $this->default_love_story_language
        );
    }

    public function shouldShowProgram(): bool
    {
        return (bool) ($this->show_program ?? true);
    }

    public function shouldShowCountdown(): bool
    {
        return (bool) ($this->show_countdown ?? true);
    }

    public function shouldShowWishes(): bool
    {
        return (bool) ($this->show_wishes ?? true);
    }

    public function shouldShowPhotoUpload(): bool
    {
        return (bool) ($this->show_photo_upload ?? true);
    }

    public function shouldShowOrganizerContact(): bool
    {
        return (bool) ($this->show_organizer_contact ?? true);
    }

    public function getCoverImageUrlAttribute(): ?string
    {
        $coverImage = $this->cover_image;

        if (is_array($coverImage)) {
            $coverImage = collect($coverImage)->first();
        }

        if (! filled($coverImage)) {
            return null;
        }

        $coverImage = trim((string) $coverImage);

        if (filter_var($coverImage, FILTER_VALIDATE_URL)) {
            return $coverImage;
        }

        $coverImage = ltrim($coverImage, '/');

        foreach (['storage/', 'public/'] as $prefix) {
            if (str_starts_with($coverImage, $prefix)) {
                $coverImage = substr($coverImage, strlen($prefix));
            }
        }

        return Storage::disk('public')->exists($coverImage)
            ? Storage::disk('public')->url($coverImage)
            : null;
    }

    public function getEffectiveWelcomeMessageAttribute(): ?string
    {
        return filled($this->welcome_message)
            ? (string) $this->welcome_message
            : null;
    }

    public function getEffectiveOrganizerPhoneAttribute(): ?string
    {
        return $this->organizer_phone
            ?: $this->contact_person_phone
            ?: config('app.organizer_phone')
            ?: config('services.elive.contact_phone');
    }

    public function getProgramItemsAttribute(): array
    {
        if (! filled($this->program)) {
            return [
                'Guest Arrival',
                'Opening Prayer',
                'Welcome Remarks',
                'Main Ceremony',
                'Photos',
                'Closing',
            ];
        }

        return collect(preg_split('/\r\n|\r|\n/', (string) $this->program))
            ->map(fn ($item) => trim($item))
            ->filter()
            ->values()
            ->all();
    }

    public function getPublicSummaryAttribute(): ?string
    {
        if (! $this->canBeShownPublicly() || ! $this->public_show_welcome) {
            return null;
        }

        return filled($this->welcome_message)
            ? str($this->welcome_message)->stripTags()->squish()->limit(180)->toString()
            : null;
    }

    /*
    |--------------------------------------------------------------------------
    | Display Accessors
    |--------------------------------------------------------------------------
    */

    public function getNameAttribute(): ?string
    {
        return $this->title;
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->title ?: 'Untitled Event';
    }

    public function getEventTypeDisplayAttribute(): string
    {
        if (! $this->event_type) {
            return 'Not set';
        }

        return self::eventTypes()[$this->event_type] ?? ucfirst(str_replace('_', ' ', (string) $this->event_type));
    }

    public function getStatusDisplayAttribute(): string
    {
        return $this->display_status_label;
    }

    public function getVenueDisplayAttribute(): string
    {
        return $this->venue_name ?: $this->venue_address ?: 'Venue not set';
    }

    public function getFullVenueDisplayAttribute(): string
    {
        if ($this->venue_name && $this->venue_address) {
            return $this->venue_name . ', ' . $this->venue_address;
        }

        return $this->venue_name ?: $this->venue_address ?: 'Venue not set';
    }

    public function getEventDateDisplayAttribute(): string
    {
        return $this->event_date
            ? $this->event_date->format('d M Y')
            : 'Date not set';
    }

    public function getStartTimeDisplayAttribute(): string
    {
        return $this->start_time
            ? $this->start_time->format('H:i')
            : 'Time not set';
    }

    public function getEndTimeDisplayAttribute(): string
    {
        return $this->end_time
            ? $this->end_time->format('H:i')
            : 'Time not set';
    }

    public function getRsvpPendingReminderTimeDisplayAttribute(): string
    {
        return $this->effective_rsvp_pending_reminder_time;
    }

    public function getOneDayReminderTimeDisplayAttribute(): string
    {
        return $this->effective_one_day_reminder_time;
    }

    public function getEventDayReminderTimeDisplayAttribute(): string
    {
        return $this->effective_event_day_reminder_time;
    }

    public function getTimeDisplayAttribute(): string
    {
        if ($this->start_time && $this->end_time) {
            return $this->start_time->format('H:i') . ' - ' . $this->end_time->format('H:i');
        }

        if ($this->start_time) {
            return $this->start_time->format('H:i');
        }

        return 'Time not set';
    }

    public function getContactDisplayAttribute(): string
    {
        if ($this->contact_person_name && $this->contact_person_phone) {
            return $this->contact_person_name . ' - ' . $this->contact_person_phone;
        }

        return $this->contact_person_name ?: $this->contact_person_phone ?: 'Contact not set';
    }

    /*
    |--------------------------------------------------------------------------
    | Event Workspace Counts
    |--------------------------------------------------------------------------
    */

    public function getCardTypesCountAttribute(): int
    {
        return $this->cardTypes()->count();
    }

    public function getInviteesCountAttribute(): int
    {
        return $this->invitees()->count();
    }

    public function getGeneratedCardsCountAttribute(): int
    {
        return $this->generatedCards()->count();
    }

    public function getCheckInsCountAttribute(): int
    {
        return $this->checkIns()->count();
    }

    public function getInviteeUploadsCountAttribute(): int
    {
        return $this->inviteeUploads()->count();
    }

    public function getPendingInviteeUploadsCountAttribute(): int
    {
        return $this->inviteeUploads()
            ->where('status', 'pending')
            ->count();
    }

    public function getApprovedInviteeUploadsCountAttribute(): int
    {
        return $this->inviteeUploads()
            ->where('status', 'approved')
            ->count();
    }

    public function getRejectedInviteeUploadsCountAttribute(): int
    {
        return $this->inviteeUploads()
            ->where('status', 'rejected')
            ->count();
    }

    public function getAuditLogsCountAttribute(): int
    {
        return $this->auditLogs()->count();
    }

    public function getRecentAuditLogsCountAttribute(): int
    {
        return $this->recentAuditLogs()->count();
    }

    public function getSystemAuditLogsCountAttribute(): int
    {
        return $this->systemAuditLogs()->count();
    }

    public function getRsvpPendingCountAttribute(): int
    {
        return $this->invitees()
            ->where(function (Builder $query): void {
                $query
                    ->whereNull('rsvp_status')
                    ->orWhere('rsvp_status', '')
                    ->orWhere('rsvp_status', 'pending')
                    ->orWhere('rsvp_status', 'maybe');
            })
            ->count();
    }

    public function getRsvpAttendingCountAttribute(): int
    {
        return $this->invitees()
            ->where('rsvp_status', 'attending')
            ->count();
    }

    public function getRsvpNotAttendingCountAttribute(): int
    {
        return $this->invitees()
            ->where('rsvp_status', 'not_attending')
            ->count();
    }

    public function getCheckedInInviteesCountAttribute(): int
    {
        return $this->invitees()
            ->where(function ($query) {
                $query->where('check_in_status', 'checked_in')
                    ->orWhere('checked_in_count', '>', 0);
            })
            ->count();
    }

    /*
    |--------------------------------------------------------------------------
    | Older SMS Log Counts
    |--------------------------------------------------------------------------
    */

    public function getSmsSentCountAttribute(): int
    {
        return $this->smsLogs()
            ->whereIn('status', ['sent', 'delivered', 'logged'])
            ->count();
    }

    public function getSmsFailedCountAttribute(): int
    {
        return $this->smsLogs()
            ->where('status', 'failed')
            ->count();
    }

    public function getSmsPendingCountAttribute(): int
    {
        return $this->smsLogs()
            ->whereIn('status', ['pending', 'queued', 'sending'])
            ->count();
    }

    public function getInvitationSmsSentCountAttribute(): int
    {
        return $this->smsLogs()
            ->whereIn('sms_type', ['invitation', 'invitation_card'])
            ->whereIn('status', ['sent', 'delivered', 'logged'])
            ->count();
    }

    public function getReminderSmsSentCountAttribute(): int
    {
        return $this->smsLogs()
            ->whereIn('sms_type', [
                'rsvp_pending_reminder',
                'attending_reminder',
            ])
            ->whereIn('status', ['sent', 'delivered', 'logged'])
            ->count();
    }

    public function getFinalSmsSentCountAttribute(): int
    {
        return $this->smsLogs()
            ->where('sms_type', 'event_day_reminder')
            ->whereIn('status', ['sent', 'delivered', 'logged'])
            ->count();
    }

    public function getWelcomeSmsSentCountAttribute(): int
    {
        return $this->smsLogs()
            ->whereIn('sms_type', ['welcome_checkin', 'welcome_sms', 'welcome'])
            ->whereIn('status', ['accepted', 'sent', 'delivered', 'logged'])
            ->count();
    }

    public function getWelcomeSmsFailedCountAttribute(): int
    {
        return $this->smsLogs()
            ->whereIn('sms_type', ['welcome_checkin', 'welcome_sms', 'welcome'])
            ->whereIn('status', ['failed', 'rejected'])
            ->count();
    }

    /*
    |--------------------------------------------------------------------------
    | Unified Communication Counts - SMS + WhatsApp
    |--------------------------------------------------------------------------
    */

    public function getMessageLogCountAttribute(): int
    {
        return $this->messageLogs()->count();
    }

    public function getCommunicationLogsCountAttribute(): int
    {
        return $this->messageLogs()->count();
    }

    public function getCommunicationSentCountAttribute(): int
    {
        return $this->messageLogs()
            ->whereIn('status', [
                'accepted',
                'sent',
                'delivered',
                'read',
                'replied',
                'received',
                'logged',
            ])
            ->count();
    }

    public function getCommunicationLoggedCountAttribute(): int
    {
        return $this->messageLogs()
            ->where('status', 'logged')
            ->count();
    }

    public function getCommunicationPendingCountAttribute(): int
    {
        return $this->messageLogs()
            ->whereIn('status', ['pending', 'queued', 'sending'])
            ->count();
    }

    public function getCommunicationFailedCountAttribute(): int
    {
        return $this->messageLogs()
            ->whereIn('status', [
                'failed',
                'rejected',
                'undelivered',
                'expired',
            ])
            ->count();
    }

    public function getSmsMessageLogCountAttribute(): int
    {
        return $this->messageLogs()
            ->where('channel', 'sms')
            ->count();
    }

    public function getSmsMessageSentCountAttribute(): int
    {
        return $this->messageLogs()
            ->where('channel', 'sms')
            ->whereIn('status', ['sent', 'delivered', 'logged'])
            ->count();
    }

    public function getSmsMessageLoggedCountAttribute(): int
    {
        return $this->messageLogs()
            ->where('channel', 'sms')
            ->where('status', 'logged')
            ->count();
    }

    public function getSmsMessageFailedCountAttribute(): int
    {
        return $this->messageLogs()
            ->where('channel', 'sms')
            ->whereIn('status', [
                'failed',
                'rejected',
                'undelivered',
                'expired',
            ])
            ->count();
    }

    public function getWhatsappMessageLogCountAttribute(): int
    {
        return $this->messageLogs()
            ->where('channel', 'whatsapp')
            ->count();
    }

    public function getWhatsappSentCountAttribute(): int
    {
        return $this->messageLogs()
            ->where('channel', 'whatsapp')
            ->whereIn('status', ['sent', 'delivered', 'read'])
            ->count();
    }

    public function getWhatsappLoggedCountAttribute(): int
    {
        return $this->messageLogs()
            ->where('channel', 'whatsapp')
            ->where('status', 'logged')
            ->count();
    }

    public function getWhatsappFailedCountAttribute(): int
    {
        return $this->messageLogs()
            ->where('channel', 'whatsapp')
            ->whereIn('status', [
                'failed',
                'rejected',
                'undelivered',
                'expired',
            ])
            ->count();
    }

    public function getInvitationCardMessageCountAttribute(): int
    {
        return $this->messageLogs()
            ->whereIn('type', [
                'invitation_card',
                'invitation',
                'whatsapp_invitation_card',
            ])
            ->count();
    }

    public function getInvitationCardMessageSentCountAttribute(): int
    {
        return $this->messageLogs()
            ->whereIn('type', [
                'invitation_card',
                'invitation',
                'whatsapp_invitation_card',
            ])
            ->whereIn('status', ['sent', 'delivered', 'read', 'logged'])
            ->count();
    }

    public function getInvitationCardMessageFailedCountAttribute(): int
    {
        return $this->messageLogs()
            ->whereIn('type', [
                'invitation_card',
                'invitation',
                'whatsapp_invitation_card',
            ])
            ->where('status', 'failed')
            ->count();
    }
}
