<?php

namespace Tests\Feature;

use App\Mail\AdminBookingNotificationMail;
use App\Mail\BookingMail;
use App\Mail\BookingPaymentLinkMail;
use App\Mail\CustomerBookingConfirmationMail;
use App\Models\Book;
use App\Models\Cars;
use App\Models\StripeWebhookEvent;
use App\Models\User;
use App\Services\BookingPricingService;
use App\Services\CardPaymentService;
use App\Services\PaymentLinkMessage;
use App\Services\RouteService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Admin-created bookings paid through a Stripe payment link.
 *
 * Stripe, Google routing and mail are all faked: nothing leaves the machine.
 * Each test maps to one of the scenarios in the feature specification.
 */
class AdminPaymentLinkTest extends TestCase
{
    use DatabaseTransactions;

    private const WEBHOOK_SECRET = 'whsec_test_admin_payment_links';

    private User $admin;
    private Cars $car;
    private Cars $quoteCar;

    /** Checkout sessions "created" at Stripe during the test, in order. */
    private array $sessions = [];
    /** What retrieveSession() answers, keyed by session id. */
    private array $stripeState = [];
    private array $expired = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config([
            'mail.admin_recipients' => ['office@example.test'],
            'services.stripe.webhook_secret' => self::WEBHOOK_SECRET,
        ]);

        $this->admin = User::where('type', 1)->firstOrFail();
        $this->car = Cars::create([
            'name' => 'Test Saloon ' . Str::random(4), 'description' => 'Up to 4 passengers',
            'price' => 0, 'minprice' => 10, 'airport_surcharge' => 0,
            'mileage_multiplier' => 2.5, 'call_for_quote' => 0, 'sort_order' => 9001,
        ]);
        $this->quoteCar = Cars::create([
            'name' => 'Test Coach ' . Str::random(4), 'description' => 'Priced on request',
            'price' => 0, 'minprice' => 0, 'airport_surcharge' => 0,
            'call_for_quote' => 1, 'sort_order' => 9002,
        ]);

        $this->fakeRoute(20.0);
        $this->fakeStripe();
    }

    // ================================================================ helpers

    private function fakeRoute(float $miles): void
    {
        $this->mock(RouteService::class, function ($mock) use ($miles) {
            $mock->shouldReceive('directions')->andReturn([
                'ok' => true, 'distance_miles' => $miles, 'duration_minutes' => 35,
                'status' => 'OK', 'error' => null, 'legs' => [],
            ]);
            $mock->shouldReceive('distanceMiles')->andReturn($miles);
            $mock->shouldReceive('geocode')->andReturn([50.8225, -0.1372]);
        });
    }

    private function fakeStripe(): void
    {
        $test = $this;
        $this->partialMock(CardPaymentService::class, function ($mock) use ($test) {
            $mock->shouldReceive('createCheckoutSession')->andReturnUsing(function (array $params) use ($test) {
                $id = 'cs_test_' . Str::random(16);
                $test->sessions[] = ['id' => $id, 'params' => $params];
                $test->stripeState[$id] = ['status' => 'open', 'payment_status' => 'unpaid'];
                return (object) ['id' => $id, 'url' => 'https://checkout.stripe.com/c/pay/' . $id];
            });
            $mock->shouldReceive('retrieveSession')->andReturnUsing(function (string $id) use ($test) {
                return $test->stripeSession($id);
            });
            $mock->shouldReceive('expireSession')->andReturnUsing(function (string $id) use ($test) {
                if (($test->stripeState[$id]['status'] ?? null) !== 'open') {
                    throw new \RuntimeException('Only Checkout Sessions with a status of open can be expired.');
                }
                $test->stripeState[$id]['status'] = 'expired';
                $test->expired[] = $id;
            });
        });
    }

    /** A Checkout session as Stripe would return it. */
    public function stripeSession(string $id, array $overrides = []): object
    {
        $state = array_merge($this->stripeState[$id] ?? ['status' => 'open', 'payment_status' => 'unpaid'], $overrides);
        $created = collect($this->sessions)->firstWhere('id', $id);
        $amount = $created['params']['line_items'][0]['price_data']['unit_amount'] ?? 0;
        $meta = $created['params']['metadata'] ?? [];

        return (object) [
            'id' => $id,
            'status' => $state['status'],
            'payment_status' => $state['payment_status'],
            'amount_total' => $state['amount_total'] ?? $amount,
            'currency' => 'gbp',
            'payment_intent' => $state['payment_status'] === 'paid' ? ($state['payment_intent'] ?? 'pi_test_' . substr($id, 8, 10)) : null,
            'metadata' => (object) $meta,
            'customer_details' => (object) ['email' => 'casey@example.test', 'name' => 'Casey Customer'],
        ];
    }

    private function customerPays(string $sessionId): void
    {
        $this->stripeState[$sessionId] = ['status' => 'complete', 'payment_status' => 'paid'];
    }

    private function form(array $overrides = []): array
    {
        $pickupDay = Carbon::now('Europe/London')->addDays(3);

        return array_merge([
            'name' => 'Casey Customer',
            'email' => 'Casey@Example.test',
            'phone' => '07700 900123',
            'pickup' => 'Brighton Station, Queens Road, Brighton BN1 3XP',
            'dropoff' => 'Victoria Station, London SW1V 1JU',
            'stops' => [],
            'pickup_date' => $pickupDay->format('Y-m-d'),
            'pickup_time' => '09:30',
            'is_return' => '0',
            'car_id' => $this->car->id,
            'passengers' => 2,
            'bags' => 1,
            'link_hours' => 24,
        ], $overrides);
    }

    /** Fill in the form, review it and confirm: the full admin journey. */
    private function createBooking(array $overrides = []): Book
    {
        $review = $this->actingAs($this->admin)->postJson(route('admin.newbook.review'), $this->form($overrides));
        $review->assertOk()->assertJsonStructure(['redirect']);

        $token = Str::afterLast($review->json('redirect'), '/');
        $this->get($review->json('redirect'))->assertOk()->assertSee('Review booking');

        $confirm = $this->post(route('admin.newbook.confirm', $token));
        $booking = Book::where('creation_token', $token)->firstOrFail();
        $confirm->assertRedirect(route('admin.paylink.show', $booking->id));

        return $booking;
    }

    private function webhook(string $type, object|array $object, ?string $eventId = null, ?string $secret = null)
    {
        $payload = json_encode([
            'id' => $eventId ?? 'evt_test_' . Str::random(14),
            'object' => 'event',
            'type' => $type,
            'data' => ['object' => json_decode(json_encode($object), true)],
        ]);
        $t = time();
        $sig = 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $payload, $secret ?? self::WEBHOOK_SECRET);

        return $this->call('POST', '/stripe/webhook', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => $sig,
            'CONTENT_TYPE' => 'application/json',
        ], $payload);
    }

    private function events(Book $booking, string $event): int
    {
        return collect($booking->fresh()->timeline)->where('event', $event)->count();
    }

    // ================================================================ 1. create

    public function test_1_admin_creates_a_booking_and_its_payment_link(): void
    {
        $booking = $this->createBooking();

        $this->assertSame('admin', $booking->source);
        $this->assertSame($this->admin->id, $booking->created_by_admin_id);
        $this->assertSame('casey@example.test', $booking->email, 'email is normalised');
        $this->assertSame('PENDING APPROVAL', $booking->status);
        $this->assertSame('pending_payment', $booking->payment_status);
        $this->assertSame('stripe', $booking->payment_method);
        $this->assertEquals(50.00, (float) $booking->price, '20 miles x £2.50');
        $this->assertEquals(50.00, (float) $booking->quoted_price);
        $this->assertSame('active', $booking->payment_link_status);
        $this->assertCount(1, $this->sessions);
        $this->assertSame($this->sessions[0]['id'], $booking->stripe_session_id);
        $this->assertSame(1, $this->events($booking, 'Booking Created by Admin'));
        $this->assertSame(1, $this->events($booking, 'Payment Link Generated'));

        $this->get(route('admin.paylink.show', $booking->id))
            ->assertOk()
            ->assertSee($booking->paymentShareUrl())
            ->assertSee('Send on WhatsApp')
            ->assertSee('Email to customer');

        // Confirming the same draft again (double click / back button) never makes a second booking.
        $this->post(route('admin.newbook.confirm', $booking->creation_token))
            ->assertRedirect(route('admin.paylink.show', $booking->id));
        $this->assertSame(1, Book::where('creation_token', $booking->creation_token)->count());
        $this->assertCount(1, $this->sessions);
    }

    public function test_booking_pages_are_admin_only(): void
    {
        $customer = User::where('type', 0)->first() ?? User::create([
            'name' => 'Some Customer', 'email' => 'cust' . Str::random(6) . '@example.test',
            'password' => bcrypt(Str::random(20)), 'type' => 0,
        ]);

        $this->get(route('admbook.create'))->assertRedirect('/login');
        // The app's role middleware sends other users to the login page.
        $this->actingAs($customer)->get(route('admbook.create'))->assertRedirect('/login');
        $this->actingAs($customer)->postJson(route('admin.newbook.quote'), ['pickup' => 'a', 'dropoff' => 'b'])->assertRedirect('/login');
        $this->actingAs($customer)->postJson(route('admin.paylink.generate', 1))->assertRedirect('/login');
        $this->actingAs($this->admin)->get(route('admbook.create'))->assertOk()->assertSee('New booking');
    }

    // ================================================================ 2. options

    public function test_2_booking_with_stops_return_flight_adjusted_fare_and_new_account(): void
    {
        $email = 'new' . Str::random(6) . '@example.test';
        $booking = $this->createBooking([
            'email' => $email,
            'create_account' => '1',
            'stops' => ['Hove Station, Hove BN3 3RG', '', 'Gatwick Airport, Horley RH6 0NP'],
            'is_return' => '1',
            'return_date' => Carbon::now('Europe/London')->addDays(5)->format('Y-m-d'),
            'return_time' => '18:15',
            'passengers' => 6,
            'bags' => 4,
            'flight_number' => 'BA2490',
            'airline' => 'British Airways',
            'flight_direction' => 'Arrival',
            'special_instructions' => 'Child seat please',
            'internal_notes' => 'Regular customer',
            'adjust_price' => '1',
            'final_price' => '90.00',
            'price_adjustment_reason' => 'Agreed discount',
            'auto_confirm_on_payment' => '1',
        ]);

        $this->assertEquals(100.00, (float) $booking->quoted_price, 'return trip doubles the distance: 40 x £2.50');
        $this->assertEquals(90.00, (float) $booking->price);
        $this->assertSame('Agreed discount', $booking->price_adjustment_reason);
        $this->assertTrue((bool) $booking->is_return);
        $this->assertSame(['Hove Station, Hove BN3 3RG', 'Gatwick Airport, Horley RH6 0NP'], $booking->stops()->pluck('address')->all());
        $this->assertSame('BA2490', $booking->flight_number);
        $this->assertSame(6, (int) $booking->passengers);
        $this->assertTrue($booking->auto_confirm_on_payment);
        $this->assertNotNull($booking->user_id);
        $this->assertSame(0, (int) User::find($booking->user_id)->getRawOriginal('type'));
        $this->assertSame(1, $this->events($booking, 'Fare Adjusted'));
        $this->assertSame(9000, $this->sessions[0]['params']['line_items'][0]['price_data']['unit_amount'], 'Stripe charges the adjusted fare');

        // A vehicle priced on request is booked with the agreed fare.
        $coach = $this->createBooking(['car_id' => $this->quoteCar->id, 'final_price' => '420']);
        $this->assertNull($coach->quoted_price);
        $this->assertEquals(420.00, (float) $coach->price);
    }

    // ================================================================ 3. pricing

    public function test_3_live_prices_come_from_the_website_pricing_engine(): void
    {
        $quote = $this->actingAs($this->admin)->postJson(route('admin.newbook.quote'), [
            'pickup' => 'Brighton BN1 1AA', 'dropoff' => 'London SW1A 1AA', 'stops' => [], 'is_return' => 0,
        ])->assertOk()->json();

        $engine = app(BookingPricingService::class)->quote(['pickup' => 'Brighton BN1 1AA', 'dropoff' => 'London SW1A 1AA']);

        foreach ($engine['cars'] as $car) {
            $admin = collect($quote['cars'])->firstWhere('id', $car->id);
            $this->assertNotNull($admin, 'every website vehicle is offered');
            $car->call_for_quote
                ? $this->assertNull($admin['price'], $car->name)
                : $this->assertEquals(round((float) $car->calculated_price, 2), $admin['price'], $car->name);
        }
        $this->assertEquals(50.00, collect($quote['cars'])->firstWhere('id', $this->car->id)['price']);
        $this->assertTrue(collect($quote['cars'])->firstWhere('id', $this->quoteCar->id)['call_for_quote']);

        $return = $this->postJson(route('admin.newbook.quote'), [
            'pickup' => 'Brighton BN1 1AA', 'dropoff' => 'London SW1A 1AA', 'is_return' => 1,
        ])->json();
        $this->assertEquals(100.00, collect($return['cars'])->firstWhere('id', $this->car->id)['price']);

        // The fare charged is always recomputed on the server; a posted "price" is ignored.
        $booking = $this->createBooking(['price' => '1.00', 'quoted_price' => '1.00']);
        $this->assertEquals(50.00, (float) $booking->price);
    }

    // ================================================================ 4. validation

    public function test_4_invalid_bookings_are_rejected_with_clear_errors(): void
    {
        $this->actingAs($this->admin);
        $london = Carbon::now('Europe/London');

        $cases = [
            'pickup_time' => ['pickup_date' => $london->copy()->subDay()->format('Y-m-d')],
            'return_time' => ['is_return' => '1', 'return_date' => $london->copy()->addDays(3)->format('Y-m-d'), 'return_time' => '08:00'],
            'passengers' => ['passengers' => 17],
            'bags' => ['bags' => 5],
            'phone' => ['phone' => 'call me'],
            'car_id' => ['car_id' => 99999999],
            'price_adjustment_reason' => ['adjust_price' => '1', 'final_price' => '40'],
            'final_price' => ['car_id' => $this->quoteCar->id],
            'email' => ['email' => 'not-an-email'],
            'link_hours' => ['link_hours' => 48],
        ];

        foreach ($cases as $field => $override) {
            $this->postJson(route('admin.newbook.review'), $this->form($override))
                ->assertStatus(422)->assertJsonValidationErrors($field);
        }

        $this->assertCount(0, $this->sessions, 'nothing reaches Stripe from an invalid form');
    }

    public function test_4b_short_journeys_need_a_minimum_distance_override_with_reason(): void
    {
        $this->fakeRoute(3.0); // below the 8-mile minimum
        $this->actingAs($this->admin);

        $this->postJson(route('admin.newbook.review'), $this->form())
            ->assertStatus(422)->assertJsonValidationErrors('min_distance_override');
        $this->postJson(route('admin.newbook.review'), $this->form(['min_distance_override' => '1']))
            ->assertStatus(422)->assertJsonValidationErrors('min_distance_override_reason');
        $this->postJson(route('admin.newbook.review'), $this->form(['min_distance_override' => '1', 'min_distance_override_reason' => 'Agreed by phone']))
            ->assertOk();
    }

    // ================================================================ 5. link

    public function test_5_payment_link_is_created_for_the_exact_amount_and_reused(): void
    {
        $booking = $this->createBooking();
        $params = $this->sessions[0]['params'];

        $this->assertSame('payment', $params['mode']);
        $this->assertSame(5000, $params['line_items'][0]['price_data']['unit_amount']);
        $this->assertSame('gbp', $params['line_items'][0]['price_data']['currency']);
        $this->assertSame((string) $booking->id, $params['metadata']['booking_id']);
        $this->assertSame($booking->booking_id, $params['metadata']['booking_ref']);
        $this->assertSame('casey@example.test', $params['customer_email']);
        $this->assertLessThan(now()->addDay()->timestamp, $params['expires_at'], 'Stripe allows under 24 hours');
        $this->assertGreaterThan(now()->addHours(23)->timestamp, $params['expires_at']);

        // A second "generate" while the link is open returns the same link.
        $this->postJson(route('admin.paylink.generate', $booking->id), [])->assertOk()->assertJson(['ok' => true]);
        $this->assertCount(1, $this->sessions);

        // The shared URL forwards to the open Checkout session.
        $this->get($booking->paymentShareUrl())->assertRedirect('https://checkout.stripe.com/c/pay/' . $booking->stripe_session_id);

        // A shorter link lifetime is honoured.
        $short = $this->createBooking(['link_hours' => 3]);
        $this->assertTrue($short->fresh()->payment_link_expires_at->between(now()->addMinutes(170), now()->addMinutes(180)));
    }

    // ================================================================ 6. customer pays

    public function test_6_customer_pays_and_returns_to_the_site(): void
    {
        $booking = $this->createBooking(['auto_confirm_on_payment' => '1']);
        $this->customerPays($booking->stripe_session_id);

        $this->get('/success?session_id=' . $booking->stripe_session_id)
            ->assertRedirect(route('booking.confirmation', $booking->access_token))
            ->assertSessionHas('success', 'Your payment was received and your booking is confirmed.');

        $booking->refresh();
        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame('CONFIRMED', $booking->status);
        $this->assertSame('paid', $booking->payment_link_status);
        $this->assertEquals(50.00, (float) $booking->amount_paid);
        $this->assertEquals(0.0, (float) $booking->outstanding_amount);
        $this->assertStringStartsWith('pi_test_', $booking->refund_transaction_reference, 'refunds keep working');
        $this->assertSame('customer return page', $booking->stripe_payment_details['confirmed_via']);

        Mail::assertSent(BookingMail::class, fn ($m) => $m->hasTo('casey@example.test'));
        Mail::assertSent(AdminBookingNotificationMail::class, fn ($m) => $m->hasTo('office@example.test'));

        // Without auto-confirm it waits for approval and gets the usual "received" email.
        $other = $this->createBooking();
        $this->customerPays($other->stripe_session_id);
        $this->get('/success?session_id=' . $other->stripe_session_id);
        $this->assertSame('PENDING APPROVAL', $other->fresh()->status);
        $this->assertSame('paid', $other->fresh()->payment_status);
        Mail::assertSent(CustomerBookingConfirmationMail::class, fn ($m) => $m->hasTo('casey@example.test'));

        $this->get(route('booking.confirmation', $booking->access_token))->assertOk()->assertDontSee('Pay £50.00 now');
    }

    public function test_return_page_never_marks_a_payment_link_paid_without_stripe(): void
    {
        $booking = $this->createBooking();
        $this->partialMock(CardPaymentService::class, function ($mock) {
            $mock->shouldReceive('retrieveSession')->andThrow(new \RuntimeException('Stripe is down'));
        });

        $this->get('/success?session_id=' . $booking->stripe_session_id)
            ->assertSessionHas('success', 'Thank you. We are confirming your payment with Stripe and will email you as soon as it is through.');
        $this->assertSame('pending_payment', $booking->fresh()->payment_status);
    }

    // ================================================================ 7. webhook

    public function test_7_signed_webhook_records_the_payment(): void
    {
        $booking = $this->createBooking();
        $this->customerPays($booking->stripe_session_id);
        $session = $this->stripeSession($booking->stripe_session_id);

        // Forged or unsigned requests are refused and change nothing.
        $this->webhook('checkout.session.completed', $session, null, 'whsec_wrong')->assertStatus(400);
        $this->call('POST', '/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(400);
        $this->assertSame('pending_payment', $booking->fresh()->payment_status);

        $this->webhook('checkout.session.completed', $session)->assertOk()->assertJson(['received' => true]);

        $booking->refresh();
        $this->assertSame('paid', $booking->payment_status);
        $this->assertSame('paid', $booking->payment_link_status);
        $this->assertSame('Stripe webhook', $booking->stripe_payment_details['confirmed_via']);
        $this->assertSame('PENDING APPROVAL', $booking->status);
        $this->assertSame('recorded', StripeWebhookEvent::where('book_id', $booking->id)->value('outcome'));

        // The admin page shows the payment.
        $this->get(route('admin.paylink.show', $booking->id))->assertSee('Payment confirmation')->assertSee($booking->refund_transaction_reference);
    }

    public function test_webhook_refuses_to_run_without_a_signing_secret(): void
    {
        config(['services.stripe.webhook_secret' => null]);
        $this->call('POST', '/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(500);
    }

    // ================================================================ 8. failure

    public function test_8_failed_payments_never_mark_the_booking_paid(): void
    {
        $booking = $this->createBooking();
        $id = $booking->stripe_session_id;

        // Declined card on the Checkout page: noted, link stays open.
        $this->webhook('payment_intent.payment_failed', [
            'id' => 'pi_test_declined', 'object' => 'payment_intent',
            'metadata' => ['booking_id' => (string) $booking->id],
            'last_payment_error' => ['message' => 'Your card was declined.'],
        ])->assertOk();
        $this->assertSame('pending_payment', $booking->fresh()->payment_status);
        $this->assertSame('active', $booking->fresh()->payment_link_status);
        $this->assertSame(1, $this->events($booking, 'Payment Attempt Failed'));

        // Checkout completed but the money has not cleared yet.
        $this->webhook('checkout.session.completed', $this->stripeSession($id, ['status' => 'complete', 'payment_status' => 'unpaid']))->assertOk();
        $this->assertSame('pending_payment', $booking->fresh()->payment_status);

        // ...and then it failed.
        $this->webhook('checkout.session.async_payment_failed', $this->stripeSession($id, ['status' => 'complete', 'payment_status' => 'unpaid']))->assertOk();
        $booking->refresh();
        $this->assertSame('payment_failed', $booking->payment_status);
        $this->assertSame('failed', $booking->payment_link_status);
        $this->assertFalse($booking->isPaid());
        $this->assertSame('PENDING APPROVAL', $booking->status, 'the booking stays open for a new link');

        // Customer page explains, with no pay button.
        $this->get(route('booking.confirmation', $booking->access_token))->assertOk()->assertSee('Your payment did not go through');

        // A payment for a different amount is recorded but flagged, never treated as fully paid.
        $other = $this->createBooking();
        $this->stripeState[$other->stripe_session_id] = ['status' => 'complete', 'payment_status' => 'paid', 'amount_total' => 100];
        $this->webhook('checkout.session.completed', $this->stripeSession($other->stripe_session_id))->assertOk();
        $this->assertSame('partially_paid', $other->fresh()->payment_status);
        $this->assertSame(1, $this->events($other, 'Payment Amount Mismatch'));
    }

    // ================================================================ 9. expiry

    public function test_9_expired_link_can_be_replaced_and_the_shared_url_keeps_working(): void
    {
        $booking = $this->createBooking();
        $first = $booking->stripe_session_id;
        $shareUrl = $booking->paymentShareUrl();

        $this->stripeState[$first]['status'] = 'expired';
        $this->webhook('checkout.session.expired', $this->stripeSession($first))->assertOk();
        $booking->refresh();
        $this->assertSame('expired', $booking->payment_link_status);
        $this->assertSame('PENDING APPROVAL', $booking->status, 'an unpaid link never cancels an office booking');

        $this->get($shareUrl)->assertRedirect(route('booking.confirmation', $booking->access_token))
            ->assertSessionHas('error');

        $res = $this->actingAs($this->admin)->postJson(route('admin.paylink.generate', $booking->id), ['hours' => 6, 'replace' => true]);
        $res->assertOk()->assertJson(['ok' => true, 'state' => 'active']);
        $this->assertStringContainsString('Send on WhatsApp', $res->json('panel'));

        $booking->refresh();
        $this->assertNotSame($first, $booking->stripe_session_id);
        $this->assertSame('active', $booking->payment_link_status);
        $this->assertSame($shareUrl, $booking->paymentShareUrl(), 'the link already sent stays valid');
        $this->get($shareUrl)->assertRedirect('https://checkout.stripe.com/c/pay/' . $booking->stripe_session_id);

        // Replacing an OPEN link closes the old Stripe session first.
        $second = $booking->stripe_session_id;
        $this->postJson(route('admin.paylink.generate', $booking->id), ['replace' => true])->assertOk();
        $this->assertContains($second, $this->expired);
        $this->assertSame(1, $this->events($booking, 'Payment Link Expired'));
        $this->assertSame(2, $this->events($booking, 'Payment Link Replaced'));

        // A link that was paid while being replaced is recorded, not replaced.
        $third = $booking->fresh()->stripe_session_id;
        $this->customerPays($third);
        $this->postJson(route('admin.paylink.generate', $booking->id), ['replace' => true])->assertOk();
        $this->assertSame('paid', $booking->fresh()->payment_status);
        $this->assertSame($third, $booking->fresh()->stripe_session_id);

        // Paid bookings cannot get another link.
        $this->postJson(route('admin.paylink.generate', $booking->id), ['replace' => true])
            ->assertStatus(422)->assertJson(['ok' => false]);
    }

    public function test_customer_backing_out_of_checkout_keeps_the_booking(): void
    {
        $booking = $this->createBooking();
        $this->get($booking->paymentShareUrl() . '?cancelled=1')
            ->assertRedirect(route('booking.confirmation', $booking->access_token))
            ->assertSessionHas('error');
        $this->assertSame('PENDING APPROVAL', $booking->fresh()->status);
        $this->assertSame('active', $booking->fresh()->payment_link_status);
        $this->get(route('booking.confirmation', $booking->access_token))->assertSee('Pay £50.00 now');
    }

    // ================================================================ 10. WhatsApp

    public function test_10_whatsapp_message_carries_the_summary_total_and_link(): void
    {
        $booking = $this->createBooking(['stops' => ['Hove Station, Hove BN3 3RG']]);
        $message = app(PaymentLinkMessage::class);
        $text = $message->whatsappText($booking->fresh());

        $this->assertStringStartsWith('Hello Casey,', $text);
        foreach ([$booking->booking_id, 'Brighton Station', 'Hove Station', 'Victoria Station', '*Total to pay: £50.00*', $booking->paymentShareUrl(), 'valid until', '01273 757373'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        $this->assertStringStartsWith('https://wa.me/447700900123?text=', $message->whatsappUrl($booking->fresh()));
        $this->assertSame($text, rawurldecode(Str::after($message->whatsappUrl($booking->fresh()), '?text=')));

        $this->assertSame('447700900123', $message->whatsappNumber('+44 (0)7700 900123'));
        $this->assertSame('33612345678', $message->whatsappNumber('0033 6 12 34 56 78'));
        $this->assertNull($message->whatsappNumber('123'));

        $this->actingAs($this->admin)->postJson(route('admin.paylink.whatsapp', $booking->id))->assertOk();
        $this->assertSame(1, $this->events($booking, 'Payment Link Shared on WhatsApp'));
        $this->assertNotNull($booking->fresh()->payment_link_last_sent_at);
    }

    // ================================================================ 11. email

    public function test_11_payment_link_email_is_sent_with_the_same_link(): void
    {
        $booking = $this->createBooking();

        $this->actingAs($this->admin)->postJson(route('admin.paylink.email', $booking->id))
            ->assertOk()->assertJson(['ok' => true]);

        Mail::assertSent(BookingPaymentLinkMail::class, fn ($m) => $m->hasTo('casey@example.test') && $m->booking->is($booking));
        $this->assertNotNull($booking->fresh()->payment_link_last_sent_at);
        $this->assertSame(1, $this->events($booking, 'Payment Link Emailed'));

        $html = (new BookingPaymentLinkMail($booking->fresh()))->render();
        $this->assertStringContainsString($booking->paymentShareUrl(), $html);
        $this->assertStringContainsString('Pay £50.00 securely', $html);
        $this->assertStringContainsString($booking->booking_id, $html);
        $this->assertStringContainsString('Please pay by', $html);

        // No email for a link that is no longer open.
        $booking->update(['payment_link_status' => 'expired']);
        $this->postJson(route('admin.paylink.email', $booking->id))->assertStatus(422);
        Mail::assertSentCount(1);
    }

    public function test_email_failure_is_reported_not_hidden(): void
    {
        $booking = $this->createBooking();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP connection refused'));

        $this->actingAs($this->admin)->postJson(route('admin.paylink.email', $booking->id))
            ->assertStatus(502)->assertJson(['ok' => false]);
        $this->assertSame(1, $this->events($booking, 'Payment Link Email Failed'));
        $this->assertNull($booking->fresh()->payment_link_last_sent_at);
    }

    // ================================================================ 12. duplicates

    public function test_12_duplicate_webhooks_and_confirmations_record_one_payment(): void
    {
        $booking = $this->createBooking();
        $this->customerPays($booking->stripe_session_id);
        $session = $this->stripeSession($booking->stripe_session_id);

        $this->webhook('checkout.session.completed', $session, 'evt_test_dupe_1')->assertOk();
        $this->webhook('checkout.session.completed', $session, 'evt_test_dupe_1')->assertOk()->assertJson(['duplicate' => true]);
        $this->webhook('checkout.session.async_payment_succeeded', $session, 'evt_test_dupe_2')->assertOk();
        $this->get('/success?session_id=' . $booking->stripe_session_id);
        $this->actingAs($this->admin)->postJson(route('admin.paylink.status', $booking->id))->assertOk()->assertJson(['paid' => true]);

        $this->assertSame(1, $this->events($booking, 'Payment Received'));
        $this->assertSame(1, StripeWebhookEvent::where('event_id', 'evt_test_dupe_1')->count());
        $this->assertSame('duplicate', StripeWebhookEvent::where('event_id', 'evt_test_dupe_2')->value('outcome'));
        Mail::assertSentCount(2); // customer + office, once
        $this->assertEquals(50.00, (float) $booking->fresh()->amount_paid);
    }

    // ================================================================ 13. existing flows

    public function test_13_website_bookings_keep_their_existing_behaviour(): void
    {
        // A web card booking paid through the webhook goes through the original markPaid path.
        $web = Book::create([
            'booking_id' => 'BKG-T' . Str::random(8), 'source' => 'web',
            'name' => 'Web Customer', 'email' => 'web@example.test', 'phone' => '07000 000000',
            'pickup' => 'Brighton', 'dropoff' => 'Gatwick Airport',
            'pickup_date' => now()->addDays(3)->toDateString(), 'pickup_time' => '10:00',
            'price' => 75, 'amount_paid' => 0, 'outstanding_amount' => 75,
            'payment_method' => 'stripe', 'payment_status' => 'pending_payment',
            'stripe_session_id' => 'cs_test_web_' . Str::random(10), 'status' => 'PENDING APPROVAL',
        ]);
        $this->webhook('checkout.session.completed', [
            'id' => $web->stripe_session_id, 'object' => 'checkout.session', 'status' => 'complete',
            'payment_status' => 'paid', 'payment_intent' => 'pi_test_web', 'amount_total' => 7500, 'currency' => 'gbp',
            'metadata' => [],
        ])->assertOk();

        $web->refresh();
        $this->assertSame('paid', $web->payment_status);
        $this->assertSame('Stripe (online)', $web->payment_confirmed_by);
        $this->assertNull($web->payment_link_status);
        $this->assertSame('Pay in Car', (new Book(['payment_method' => 'stripe', 'payment_status' => 'pending_payment']))->payment_method_display);

        // Expired web checkouts are still handled by the existing timeout, not the webhook.
        $this->webhook('checkout.session.expired', ['id' => 'cs_test_unknown', 'object' => 'checkout.session', 'metadata' => []])
            ->assertOk();

        // The unpaid-card sweep never touches office bookings.
        $office = $this->createBooking();
        Book::where('id', $office->id)->update(['created_at' => now()->subHours(5)]);
        app(CardPaymentService::class)->cancelAbandoned();
        $this->assertSame('PENDING APPROVAL', $office->fresh()->status);

        // Website pages still load.
        $this->get(route('booking.confirmation', $web->access_token))->assertOk()->assertSee($web->booking_id);
        $this->get('/')->assertOk();
    }

    public function test_cancelling_or_repricing_a_booking_closes_its_open_link(): void
    {
        $booking = $this->createBooking();
        $session = $booking->stripe_session_id;

        $this->actingAs($this->admin)->post(route('admin.book.cancel', $booking->id), ['cancellation_reason' => 'Customer changed plans'])
            ->assertRedirect();
        $booking->refresh();
        $this->assertSame('CANCELLED', $booking->status);
        $this->assertSame('void', $booking->payment_link_status);
        $this->assertContains($session, $this->expired);
        $this->get($booking->paymentShareUrl())->assertSessionHas('error');

        // Money that still arrives for a closed booking is flagged for refund.
        $late = $this->createBooking();
        $this->customerPays($late->stripe_session_id);
        $this->post(route('admin.book.reject', $late->id), ['rejection_reason' => 'No driver']);
        $late->refresh();
        $this->assertSame('REJECTED', $late->status);
        $this->assertNotNull($late->stripe_payment_details, 'the payment made just before rejecting was recorded');
    }
}
