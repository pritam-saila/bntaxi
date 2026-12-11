<?php

namespace App\Services;

use App\Models\Book;
use App\Models\BookingStop;
use App\Models\Cars;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Bookings created by staff on a customer's behalf.
 *
 * Uses the same pricing engine (BookingPricingService) and the same booking
 * rules as the customer website; the only extras are what the office needs:
 * pricing a "call for quote" vehicle, adjusting a fare with a reason, and
 * overriding the minimum-distance rule with a reason. The fare is always
 * worked out here on the server; nothing posted by the browser is trusted
 * as an amount to charge.
 */
class AdminBookingService
{
    /** Local time used for "not in the past" checks; bookings are UK journeys. */
    public const TIMEZONE = 'Europe/London';

    /** Same limits as the customer booking form. */
    public const MAX_PASSENGERS = 16;
    public const MAX_BAGS = 4;
    public const MAX_STOPS = 10;

    public function __construct(
        private BookingPricingService $pricing,
        private RouteService $routes
    ) {
    }

    /**
     * Live quote for the booking form: every vehicle, priced exactly as the
     * customer quote page prices it.
     */
    public function quote(array $input): array
    {
        $quote = $this->pricing->quote([
            'pickup'    => $input['pickup'] ?? '',
            'dropoff'   => $input['dropoff'] ?? '',
            'stops'     => $this->cleanStops($input['stops'] ?? []),
            'is_return' => !empty($input['is_return']),
        ]);

        return [
            'ok'               => $quote['route']['ok'],
            'error'            => $quote['route']['error'],
            'distance'         => round((float) $quote['distance'], 2),
            'duration_minutes' => (int) $quote['duration_minutes'],
            'duration_human'   => RouteService::humanDuration($quote['duration_minutes']),
            'is_airport_trip'  => $quote['is_airport_trip'],
            'minimum'          => $quote['minimum'],
            'cars'             => collect($quote['cars'])->map(fn ($car) => [
                'id'             => $car->id,
                'name'           => $car->name,
                'description'    => strip_tags((string) $car->description),
                'image'          => $car->image ? url(\Illuminate\Support\Facades\Storage::url($car->image)) : null,
                'call_for_quote' => (bool) $car->call_for_quote,
                'price'          => $car->call_for_quote ? null : round((float) $car->calculated_price, 2),
            ])->values()->all(),
        ];
    }

    /**
     * Validate the form and price it on the server.
     *
     * @return array the draft: cleaned input + a priced quote snapshot
     * @throws ValidationException
     */
    public function buildDraft(array $input): array
    {
        $data = $this->validate($input);

        $stops = $this->cleanStops($data['stops'] ?? []);
        $isReturn = !empty($data['is_return']);

        $quote = $this->pricing->quote([
            'pickup'      => $data['pickup'],
            'dropoff'     => $data['dropoff'],
            'stops'       => $stops,
            'is_return'   => $isReturn,
            'only_car_id' => (int) $data['car_id'],
        ]);

        if (!$quote['route']['ok']) {
            throw ValidationException::withMessages([
                'pickup' => 'We could not work out a driving route for these addresses: '
                    . ($quote['route']['error'] ?: 'please check them and try again') . '.',
            ]);
        }

        $car = $quote['cars'][0] ?? null;
        if (!$car) {
            throw ValidationException::withMessages(['car_id' => 'Please choose a vehicle.']);
        }

        // ---- minimum journey distance (same rule as the website) -------
        $minimum = $quote['minimum'];
        $override = !empty($data['min_distance_override']);
        if ($minimum['blocked']) {
            if (!$override) {
                throw ValidationException::withMessages([
                    'min_distance_override' => 'This journey is ' . number_format($minimum['distance_miles'], 1)
                        . ' miles, below the ' . $this->miles($minimum['minimum_miles'])
                        . '-mile minimum. Tick "Override minimum distance" and give a reason to continue.',
                ]);
            }
            if (blank($data['min_distance_override_reason'] ?? null)) {
                throw ValidationException::withMessages([
                    'min_distance_override_reason' => 'Please give a reason for overriding the minimum distance.',
                ]);
            }
        }

        // ---- fare ------------------------------------------------------
        $callForQuote = (bool) $car->call_for_quote;
        $quoted = $callForQuote ? null : round((float) $car->calculated_price, 2);
        $final = $quoted;
        $reason = trim((string) ($data['price_adjustment_reason'] ?? ''));

        if (!empty($data['adjust_price']) || $callForQuote) {
            if (!isset($data['final_price']) || $data['final_price'] === '' || $data['final_price'] === null) {
                throw ValidationException::withMessages([
                    'final_price' => $callForQuote
                        ? $car->name . ' is priced on request. Enter the agreed fare.'
                        : 'Enter the adjusted fare, or untick "Adjust fare".',
                ]);
            }
            $final = round((float) $data['final_price'], 2);

            if ($quoted !== null && abs($final - $quoted) >= 0.005 && $reason === '') {
                throw ValidationException::withMessages([
                    'price_adjustment_reason' => 'Please give a reason for changing the fare from £' . number_format($quoted, 2) . '.',
                ]);
            }
            if ($callForQuote && $reason === '') {
                $reason = 'Fare agreed with the customer (vehicle priced on request).';
            }
        }

        if ($final === null || $final < 0.5) {
            throw ValidationException::withMessages(['final_price' => 'The fare must be at least £0.50.']);
        }

        return [
            'input' => array_merge($data, ['stops' => $stops, 'is_return' => $isReturn]),
            'quote' => [
                'distance'         => round((float) $quote['distance'], 2),
                'duration_minutes' => (int) $quote['duration_minutes'],
                'one_way_distance' => round((float) $quote['one_way_distance'], 2),
                'distancearr'      => $quote['distancearr'],
                'is_airport_trip'  => $quote['is_airport_trip'],
                'legs'             => $quote['route']['legs'],
                'minimum'          => $minimum,
            ],
            'car' => [
                'id'             => $car->id,
                'name'           => $car->name,
                'description'    => strip_tags((string) $car->description),
                'call_for_quote' => $callForQuote,
            ],
            'pricing' => [
                'quoted'     => $quoted,
                'final'      => $final,
                'adjustment' => $quoted !== null ? round($final - $quoted, 2) : null,
                'reason'     => ($quoted === null || abs($final - $quoted) >= 0.005) ? ($reason ?: null) : null,
            ],
            'priced_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Turn a reviewed draft into a booking. The same draft token can only
     * ever create one booking: a repeat (double click, back button, retry)
     * returns the booking that already exists.
     */
    public function createFromDraft(array $draft, string $token, User $admin): Book
    {
        if ($existing = Book::where('creation_token', $token)->first()) {
            return $existing;
        }

        $in = $draft['input'];
        $actor = $admin->name ?: 'Administrator';

        try {
            return DB::transaction(function () use ($draft, $in, $token, $admin, $actor) {
                $booking = new Book();
                $booking->booking_id = $this->newReference();
                $booking->creation_token = $token;
                $booking->created_by_admin_id = $admin->id;
                $booking->source = 'admin';
                $booking->user_id = $this->customerAccountId($in);

                $booking->name = $in['name'];
                $booking->email = $in['email'];
                $booking->phone = $in['phone'];

                $booking->pickup = $in['pickup'];
                $booking->dropoff = $in['dropoff'];
                $booking->pickup_date = $in['pickup_date'];
                $booking->pickup_time = $in['pickup_time'];
                $booking->is_return = $in['is_return'] ? 1 : 0;
                $booking->return_date = $in['is_return'] ? $in['return_date'] : null;
                $booking->return_time = $in['is_return'] ? $in['return_time'] : null;
                $booking->distance = $draft['quote']['distance'];
                $booking->duration_minutes = $draft['quote']['duration_minutes'];
                $booking->distancearr = $draft['quote']['distancearr'];
                $booking->vias = $draft['quote']['distancearr'];

                $booking->car_id = $draft['car']['id'];
                $booking->passengers = $in['passengers'];
                $booking->bags = $in['bags'];

                foreach (['flight_number', 'airline', 'flight_airport', 'flight_direction',
                          'flight_origin_destination', 'flight_scheduled_time'] as $field) {
                    $booking->{$field} = $in[$field] ?? null;
                }
                $booking->special_instructions = $in['special_instructions'] ?? null;
                $booking->internal_notes = $in['internal_notes'] ?? null;

                $booking->quoted_price = $draft['pricing']['quoted'];
                $booking->price = $draft['pricing']['final'];
                $booking->price_adjustment_reason = $draft['pricing']['reason'];

                if ($draft['quote']['minimum']['blocked']) {
                    $booking->min_distance_override = true;
                    $booking->min_distance_override_reason = $in['min_distance_override_reason'] ?? null;
                    $booking->min_distance_override_by = $actor;
                    $booking->min_distance_override_at = now();
                }

                // Paid by Stripe payment link only.
                $booking->payment_method = 'stripe';
                $booking->payment_status = 'pending_payment';
                $booking->amount_paid = 0;
                $booking->outstanding_amount = $booking->price;
                $booking->auto_confirm_on_payment = !empty($in['auto_confirm_on_payment']);
                $booking->status = 'PENDING APPROVAL';

                [$lat, $lng] = $this->routes->geocode($booking->pickup);
                $booking->from_lat = $lat ?: null;
                $booking->from_lng = $lng ?: null;
                [$lat, $lng] = $this->routes->geocode($booking->dropoff);
                $booking->to_lat = $lat ?: null;
                $booking->to_lng = $lng ?: null;

                $booking->save();

                foreach (array_values($in['stops']) as $i => $address) {
                    [$lat, $lng] = $this->routes->geocode($address);
                    BookingStop::create([
                        'book_id'  => $booking->id,
                        'address'  => $address,
                        'sequence' => $i + 1,
                        'lat'      => $lat ?: null,
                        'lng'      => $lng ?: null,
                    ]);
                }

                $booking->logTimeline(
                    'Booking Created by Admin',
                    'Booking created on behalf of ' . $booking->name . ' by ' . $actor . '. Fare £' . number_format((float) $booking->price, 2)
                    . ($booking->quoted_price !== null ? ' (calculated £' . number_format((float) $booking->quoted_price, 2) . ')' : ' (priced on request)')
                    . '. Awaiting payment by Stripe payment link.',
                    $actor
                );
                if ($booking->price_adjustment_reason) {
                    $booking->logTimeline('Fare Adjusted', $booking->price_adjustment_reason, $actor);
                }
                if ($booking->min_distance_override) {
                    $booking->logTimeline(
                        'Minimum Distance Overridden',
                        'Journey of ' . number_format((float) $booking->distance, 1) . ' miles is below the '
                        . $this->miles($draft['quote']['minimum']['minimum_miles']) . '-mile minimum. Reason: ' . $booking->min_distance_override_reason,
                        $actor
                    );
                }

                return $booking;
            });
        } catch (QueryException $e) {
            // Another request with the same draft won the race: use its booking.
            if ($existing = Book::where('creation_token', $token)->first()) {
                return $existing;
            }
            throw $e;
        }
    }

    /**
     * Customer search for the booking form (registered customers only).
     */
    public function searchCustomers(string $term): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }

        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term) . '%';

        return User::where('type', 0)
            ->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like);
            })
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'email', 'phone'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone])
            ->all();
    }

    /* ------------------------------------------------------------------ */

    private function validate(array $input): array
    {
        $validator = Validator::make($input, [
            'user_id'                      => 'nullable|integer',
            'create_account'               => 'nullable|boolean',
            'name'                         => 'required|string|max:255',
            'email'                        => 'required|email|max:255',
            'phone'                        => 'required|string|max:50|regex:/^[0-9+()\-\s.]{6,}$/',

            'pickup'                       => 'required|string|max:500',
            'dropoff'                      => 'required|string|max:500',
            'stops'                        => 'nullable|array|max:' . self::MAX_STOPS,
            'stops.*'                      => 'nullable|string|max:500',
            'pickup_date'                  => 'required|date_format:Y-m-d',
            'pickup_time'                  => 'required|date_format:H:i',
            'is_return'                    => 'nullable|boolean',
            'return_date'                  => 'nullable|required_if:is_return,1|date_format:Y-m-d',
            'return_time'                  => 'nullable|required_if:is_return,1|date_format:H:i',

            'car_id'                       => 'required|integer|exists:cars,id',
            'passengers'                   => 'required|integer|min:1|max:' . self::MAX_PASSENGERS,
            'bags'                         => 'required|integer|min:0|max:' . self::MAX_BAGS,

            'flight_number'                => 'nullable|string|max:50',
            'airline'                      => 'nullable|string|max:100',
            'flight_airport'               => 'nullable|string|max:150',
            'flight_direction'             => 'nullable|in:Arrival,Departure',
            'flight_origin_destination'    => 'nullable|string|max:150',
            'flight_scheduled_time'        => 'nullable|date_format:H:i',

            'special_instructions'         => 'nullable|string|max:2000',
            'internal_notes'               => 'nullable|string|max:2000',

            'adjust_price'                 => 'nullable|boolean',
            'final_price'                  => 'nullable|numeric|min:0.5|max:10000',
            'price_adjustment_reason'      => 'nullable|string|max:1000',
            'min_distance_override'        => 'nullable|boolean',
            'min_distance_override_reason' => 'nullable|string|max:1000',

            'auto_confirm_on_payment'      => 'nullable|boolean',
            'link_hours'                   => 'nullable|integer|in:' . implode(',', CardPaymentService::PAYMENT_LINK_HOUR_OPTIONS),
        ], [
            'phone.regex'          => 'Enter a valid phone number.',
            'return_date.required_if' => 'Enter the return date.',
            'return_time.required_if' => 'Enter the return time.',
            'car_id.required'      => 'Please choose a vehicle.',
            'passengers.max'       => 'A booking can carry at most ' . self::MAX_PASSENGERS . ' passengers.',
            'bags.max'             => 'A maximum of ' . self::MAX_BAGS . ' bags is allowed (2 large suitcases + 2 small bags).',
        ]);

        $validator->after(function ($v) use ($input) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }

            // Same rule as the customer form: no journeys in the past.
            $now = Carbon::now(self::TIMEZONE)->subMinutes(5);
            $pickupAt = Carbon::createFromFormat('Y-m-d H:i', $input['pickup_date'] . ' ' . $input['pickup_time'], self::TIMEZONE);
            if ($pickupAt->lt($now)) {
                $v->errors()->add('pickup_time', 'The pickup date and time are in the past.');
            }

            if (!empty($input['is_return'])) {
                $returnAt = Carbon::createFromFormat('Y-m-d H:i', $input['return_date'] . ' ' . $input['return_time'], self::TIMEZONE);
                if ($returnAt->lte($pickupAt)) {
                    $v->errors()->add('return_time', 'The return journey must be after the pickup.');
                }
            }

            if (!empty($input['user_id']) && !User::where('id', $input['user_id'])->where('type', 0)->exists()) {
                $v->errors()->add('user_id', 'That customer account could not be found.');
            }

            if (Cars::where('id', $input['car_id'])->doesntExist()) {
                $v->errors()->add('car_id', 'That vehicle is no longer available.');
            }
        });

        $data = $validator->validate();

        // Normalise booleans and trim text.
        foreach (['is_return', 'create_account', 'adjust_price', 'min_distance_override', 'auto_confirm_on_payment'] as $flag) {
            $data[$flag] = filter_var($data[$flag] ?? false, FILTER_VALIDATE_BOOLEAN);
        }
        foreach ($data as $key => $value) {
            if (is_string($value)) {
                $data[$key] = trim($value);
            }
        }
        $data['email'] = mb_strtolower($data['email']);
        $data['link_hours'] = (int) ($data['link_hours'] ?? app(CardPaymentService::class)->defaultPaymentLinkHours());

        return $data;
    }

    private function cleanStops($stops): array
    {
        return collect(is_array($stops) ? $stops : [])
            ->map(fn ($s) => trim((string) (is_array($s) ? ($s['address'] ?? '') : $s)))
            ->filter(fn ($s) => $s !== '')
            ->take(self::MAX_STOPS)
            ->values()
            ->all();
    }

    /**
     * Link the booking to a customer account, the way the website does:
     * the account the admin picked, else an existing account with this
     * email, else a new one when "create account" was ticked.
     */
    private function customerAccountId(array $in): ?int
    {
        if (!empty($in['user_id'])) {
            return (int) $in['user_id'];
        }

        $existing = User::where('type', 0)->where('email', $in['email'])->value('id');
        if ($existing) {
            return (int) $existing;
        }

        if (!empty($in['create_account'])) {
            return User::create([
                'name'     => $in['name'],
                'email'    => $in['email'],
                'phone'    => $in['phone'],
                'password' => Hash::make(Str::random(32)),
                'type'     => 0,
                'status'   => 1,
            ])->id;
        }

        return null;
    }

    private function newReference(): string
    {
        $n = time();
        while (Book::where('booking_id', 'BKG-' . $n)->exists()) {
            $n++;
        }
        return 'BKG-' . $n;
    }

    private function miles(float $miles): string
    {
        return rtrim(rtrim(number_format($miles, 1), '0'), '.');
    }
}
