<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContributionWhatsAppTemplate extends Model
{
    protected $table = 'contribution_whatsapp_templates';

    protected $fillable = ['slot', 'name', 'language_code', 'meta_id', 'business_account_id',
        'body_parameters', 'button_base_url', 'created_by', 'verified_at'];

    protected $casts = ['body_parameters' => 'integer', 'verified_at' => 'datetime'];
}
