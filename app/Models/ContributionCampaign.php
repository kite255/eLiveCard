<?php

namespace App\Models;

use App\Support\ContributionPledgeSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContributionCampaign extends Model
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_ARCHIVED = 'archived';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_COMPLETED = 'completed';

    public const MODE_CARDS = 'cards';
    public const MODE_PLEDGES = 'pledges';
    public const MODE_FULL = 'full';

    public const REGISTRATION_PRIVATE = 'private';
    public const REGISTRATION_PUBLIC = 'public';
    public const REGISTRATION_HYBRID = 'hybrid';

    protected $hidden = ['public_registration_token'];

    public const PAYMENT_DIRECT = 'direct';
    public const PAYMENT_APPROVAL = 'approval';

    public const MAX_PLEDGE_AMOUNT = 999999999999;

    protected $attributes = [
        'mode' => self::MODE_CARDS,
        'registration_mode' => self::REGISTRATION_PRIVATE,
        'show_public_target' => false,
        'require_public_otp' => false,
        'payment_verification_mode' => self::PAYMENT_DIRECT,
        'minimum_pledge_enabled' => false,
        'quick_pledge_amounts_enabled' => false,
    ];

    protected $fillable = [
        'event_id',
        'created_by',
        'campaign_type',
        'registration_mode',
        'public_payment_instructions',
        'show_public_target',
        'require_public_otp',
        'mode',
        'description',
        'deadline',
        'target_amount',
        'payment_verification_mode',
        'minimum_pledge_enabled',
        'minimum_pledge_amount',
        'quick_pledge_amounts_enabled',
        'quick_pledge_amounts',
        'name',
        'template_image',
        'pledge_whatsapp_image',
        'include_member_name',
        'name_x_percent',
        'name_y_percent',
        'name_width_percent',
        'name_font_size',
        'name_font_color',
        'name_font_family',
        'name_font_weight',
        'name_text_align',
        'whatsapp_template_overrides',
        'whatsapp_template_name',
        'whatsapp_language_code',
        'status',
    ];

    protected $casts = [
        'whatsapp_template_overrides' => 'array',
        'event_id' => 'integer',
        'include_member_name' => 'boolean',
        'created_by' => 'integer',
        'deadline' => 'date',
        'target_amount' => 'integer',
        'show_public_target' => 'boolean',
        'require_public_otp' => 'boolean',
        'minimum_pledge_enabled' => 'boolean',
        'minimum_pledge_amount' => 'integer',
        'quick_pledge_amounts_enabled' => 'boolean',
        'quick_pledge_amounts' => 'array',
        'name_x_percent' => 'float',
        'name_y_percent' => 'float',
        'name_width_percent' => 'float',
        'name_font_size' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $campaign): void {
            ContributionPledgeSettings::validateAndNormalize($campaign);
            $campaign->registration_mode ??= self::REGISTRATION_PRIVATE;
            if (! array_key_exists($campaign->registration_mode, self::registrationModes())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['registration_mode' => 'Invalid registration mode.']);
            }
            if (! $campaign->supportsPledges() && $campaign->registration_mode !== self::REGISTRATION_PRIVATE) {
                throw \Illuminate\Validation\ValidationException::withMessages(['registration_mode' => 'Public registration requires pledge management.']);
            }
            if ($campaign->registration_mode === self::REGISTRATION_PRIVATE) {
                $campaign->public_registration_token = null;
                $campaign->public_payment_instructions = null;
                $campaign->show_public_target = false;
            } elseif (blank($campaign->public_registration_token)) {
                $campaign->public_registration_token = bin2hex(random_bytes(24));
            }
            if (mb_strlen((string) $campaign->public_payment_instructions) > 2000) {
                throw \Illuminate\Validation\ValidationException::withMessages(['public_payment_instructions' => 'Payment instructions must be at most 2000 characters.']);
            }
            \App\Services\ContributionWhatsAppTemplateRegistry::validateOverrides($campaign);
            if ($campaign->isDirty('pledge_whatsapp_image') && filled($campaign->pledge_whatsapp_image)) {
                if (! $campaign->exists || ! preg_match(
                    '#^contribution-campaigns/'.preg_quote((string) $campaign->id, '#').'/pledge-whatsapp/[A-Za-z0-9_-]+\.(?:jpg|jpeg|png)$#iD',
                    (string) $campaign->pledge_whatsapp_image
                )) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['pledge_whatsapp_image' => 'Upload an image belonging to this campaign.']);
                }
            }
            \Illuminate\Support\Facades\Validator::make(['mode' => $campaign->mode, 'payment_verification_mode' => $campaign->payment_verification_mode], [
                'mode' => ['required', \Illuminate\Validation\Rule::in(array_keys(self::modes()))],
                'payment_verification_mode' => ['required', \Illuminate\Validation\Rule::in([self::PAYMENT_DIRECT, self::PAYMENT_APPROVAL])],
            ])->validate();
            if ($campaign->supportsCards() && blank($campaign->template_image)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['template_image' => 'Card-enabled campaigns require a card template.']);
            }
            if ($campaign->exists && $campaign->getOriginal('mode') !== self::MODE_CARDS) {
                if ($campaign->isDirty('mode') && ! $campaign->supportsPledges()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['mode' => 'Pledge-enabled campaigns must retain pledge management.']);
                }
                if ($campaign->isDirty('event_id')) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['event_id' => 'The associated event cannot be changed after pledge management is enabled.']);
                }
            }
        });
        static::saved(function (self $campaign): void {
            if ($campaign->wasChanged('whatsapp_template_overrides') || ($campaign->wasRecentlyCreated && $campaign->whatsapp_template_overrides)) {
                \App\Services\AuditLogService::record(action: 'contribution.campaign_whatsapp_templates_changed',
                    subject: $campaign, eventId: $campaign->event_id, description: 'Campaign WhatsApp assignments updated.',
                    newValues: ['template_ids' => $campaign->whatsapp_template_overrides], userId: auth()->id());
            }
        });
    }

    public static function modes(): array
    {
        return [
            self::MODE_CARDS => 'Contribution Cards Only',
            self::MODE_PLEDGES => 'Pledge Management Only',
            self::MODE_FULL => 'Full Contribution Management',
        ];
    }

    public function supportsCards(): bool
    {
        return in_array($this->mode, [self::MODE_CARDS, self::MODE_FULL], true);
    }

    public function supportsPledges(): bool
    {
        return in_array($this->mode, [self::MODE_PLEDGES, self::MODE_FULL], true);
    }

    public function acceptsPledges(): bool
    {
        return $this->supportsPledges() && $this->status === self::STATUS_ACTIVE;
    }

    public static function registrationModes(): array
    {
        return [
            self::REGISTRATION_PRIVATE => 'Private — registered contributors only',
            self::REGISTRATION_PUBLIC => 'Public — self-registration',
            self::REGISTRATION_HYBRID => 'Hybrid — both registration methods',
        ];
    }

    public function acceptsPublicRegistrations(): bool
    {
        return $this->acceptsPledges() && in_array($this->registration_mode, [
            self::REGISTRATION_PUBLIC, self::REGISTRATION_HYBRID,
        ], true) && filled($this->public_registration_token);
    }

    public function publicPaymentClaims(): HasMany
    {
        return $this->hasMany(ContributionPublicPaymentClaim::class);
    }

    public function acceptsPayments(): bool
    {
        return $this->supportsPledges() && in_array($this->status, [
            self::STATUS_ACTIVE, self::STATUS_PAUSED, self::STATUS_COMPLETED,
        ], true);
    }

    public function effectiveMinimumPledgeAmount(): int
    {
        return $this->minimum_pledge_enabled ? max(1, (int) $this->minimum_pledge_amount) : 1;
    }

    public function suggestedPledgeAmounts(): array
    {
        return $this->quick_pledge_amounts_enabled ? ($this->quick_pledge_amounts ?? []) : [];
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_PAUSED => 'Paused',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_ARCHIVED => 'Archived',
        ];
    }

    public static function whatsappTemplateOptions(): array
    {
        return [
            config('whatsapp_templates.contribution.name') => 'Contribution Card (Meta EN) – personalized member name',
            'contribution_card_sw' => 'Contribution Card (Swahili) – personalized member name',
            'contribution_plain' => 'Contribution Plain (English) – image and fixed text',
        ];
    }

    public static function whatsappTemplateLanguage(?string $name): string
    {
        return match ($name) {
            config('whatsapp_templates.contribution.name') => config('whatsapp_templates.contribution.language'),
            'contribution_plain' => 'en',
            default => 'sw',
        };
    }

    public static function types(): array
    {
        return [
            'wedding' => 'Wedding',
            'send_off' => 'Send-off',
            'kitchen_party' => 'Kitchen Party',
            'engagement' => 'Engagement',
            'graduation' => 'Graduation',
            'anniversary' => 'Anniversary',
            'birthday' => 'Birthday',
            'baby_shower' => 'Baby Shower',
            'religious_celebration' => 'Religious Celebration',
            'church' => 'Church Fundraising',
            'mosque' => 'Mosque Fundraising',
            'family' => 'Family Fundraising',
            'community' => 'Community Fundraising',
            'charity' => 'Charity Fundraising',
            'medical' => 'Medical Support',
            'education' => 'Education Support',
            'welfare' => 'Welfare Contributions',
            'funeral' => 'Funeral / Memorial',
            'other' => 'Other / Custom',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function committee(): HasMany
    {
        return $this->hasMany(ContributionCampaignMember::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ContributionPayment::class);
    }

    public function pledges(): \Illuminate\Database\Eloquent\Relations\HasManyThrough
    {
        return $this->hasManyThrough(ContributionPledge::class, ContributionRecipient::class);
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(ContributionRecipient::class);
    }
}
