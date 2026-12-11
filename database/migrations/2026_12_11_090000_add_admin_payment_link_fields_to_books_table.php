<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin-created bookings paid through a Stripe payment link.
 *
 * Additive only: every column is nullable (or has a default), so existing
 * bookings and the customer booking flow are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('books', function (Blueprint $table) {
            // One draft can only ever become one booking (double-submit guard).
            $table->string('creation_token', 64)->nullable()->unique()->after('access_token');
            $table->unsignedBigInteger('created_by_admin_id')->nullable()->after('creation_token');

            // Fare as priced by BookingPricingService, and why the admin changed it.
            $table->decimal('quoted_price', 10, 2)->nullable()->after('price');
            $table->text('price_adjustment_reason')->nullable()->after('quoted_price');

            // Payment link (Stripe Checkout session) shared with the customer.
            $table->string('payment_link_status', 20)->nullable()->after('stripe_session_id');
            $table->text('payment_link_url')->nullable()->after('payment_link_status');
            $table->timestamp('payment_link_created_at')->nullable()->after('payment_link_url');
            $table->timestamp('payment_link_expires_at')->nullable()->after('payment_link_created_at');
            $table->timestamp('payment_link_last_sent_at')->nullable()->after('payment_link_expires_at');
            $table->boolean('auto_confirm_on_payment')->default(false)->after('payment_link_last_sent_at');

            // What Stripe told us when the payment went through.
            $table->json('stripe_payment_details')->nullable()->after('auto_confirm_on_payment');

            $table->index('payment_link_status');
        });
    }

    public function down(): void
    {
        Schema::table('books', function (Blueprint $table) {
            $table->dropIndex(['payment_link_status']);
            $table->dropUnique(['creation_token']);
            $table->dropColumn([
                'creation_token',
                'created_by_admin_id',
                'quoted_price',
                'price_adjustment_reason',
                'payment_link_status',
                'payment_link_url',
                'payment_link_created_at',
                'payment_link_expires_at',
                'payment_link_last_sent_at',
                'auto_confirm_on_payment',
                'stripe_payment_details',
            ]);
        });
    }
};
