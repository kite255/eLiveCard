<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GateOfficerLink extends Model
{
    protected $fillable = ['event_id', 'name', 'gate_name', 'token', 'token_hash', 'revoked_at'];
    protected $hidden = ['token', 'token_hash'];
    protected $casts = ['token' => 'encrypted', 'revoked_at' => 'datetime'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function scannerUrl(): ?string
    {
        return $this->revoked_at ? null : route('gate.share.officer.show', ['event' => $this->token]);
    }
}
