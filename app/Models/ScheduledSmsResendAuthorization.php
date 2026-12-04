<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScheduledSmsResendAuthorization extends Model
{
    protected $table = 'scheduled_sms_resend_authorizations';

    protected $guarded = ['id'];
}
