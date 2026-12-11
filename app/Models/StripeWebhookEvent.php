<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A Stripe webhook event we have already handled (idempotency ledger).
 */
class StripeWebhookEvent extends Model
{
    protected $fillable = [
        'event_id',
        'type',
        'book_id',
        'outcome',
        'message',
    ];
}
