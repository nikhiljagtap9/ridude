<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\FirebaseNotificationController;
use Carbon\Carbon;
use Throwable;

class RiderAllocationService
{
    protected FareCalculationService $fareService;

    protected DriverRouteService $routeService;

    protected RouteDistanceService $routeDistanceService;


    public function __construct(
        FareCalculationService $fareService,
        DriverRouteService $routeService,
        RouteDistanceService $routeDistanceService
    ) {
        $this->fareService =
            $fareService;

        $this->routeService =
            $routeService;

        $this->routeDistanceService =
            $routeDistanceService;
    }


    /*
    |--------------------------------------------------------------------------
    | Find Best Driver Trip
    |--------------------------------------------------------------------------
    */

    // public function allocateBestTrip(
    //     int $tripRiderId
    // ): array {

    //     try {

    //         /*
    //         |--------------------------------------------------------------------------
    //         | Pending Rider Request
    //         |--------------------------------------------------------------------------
    //         */

    //         $request =
    //             DB::table(
    //                 'trip_riders'
    //             )

    //             ->where(
    //                 'id',
    //                 $tripRiderId
    //             )

    //             ->where(
    //                 'allocation_status',
    //                 'pending'
    //             )

    //             ->whereNull(
    //                 'trip_id'
    //             )

    //             ->first();


    //         if (!$request) {

    //             return [
    //                 'status' => false,
    //                 'message' =>
    //                     'Pending rider request not found.',
    //             ];
    //         }


    //         if (
    //             !$request->requested_trip_date
    //             ||
    //             !$request->requested_direction
    //         ) {

    //             return [
    //                 'status' => false,
    //                 'message' =>
    //                     'Trip date or direction missing.',
    //             ];
    //         }


    //         /*
    //         |--------------------------------------------------------------------------
    //         | Candidate Trips
    //         |--------------------------------------------------------------------------
    //         */

    //         $query =
    //             DB::table('trips')

    //                 ->where(
    //                     'trip_date',
    //                     $request
    //                         ->requested_trip_date
    //                 )

    //                 ->where(
    //                     'direction',
    //                     $request
    //                         ->requested_direction
    //                 )

    //                 ->where(
    //                     'status',
    //                     'scheduled'
    //                 )

    //                 ->whereNotNull(
    //                     'route_polyline'
    //                 );


    //         /*
    //         |--------------------------------------------------------------------------
    //         | Same Workplace
    //         |--------------------------------------------------------------------------
    //         */

    //         if (
    //             $request
    //                 ->requested_direction
    //             === 'home_to_work'
    //         ) {

    //             $query->where(
    //                 'destination_address',
    //                 $request
    //                     ->dropoff_address
    //             );

    //         } else {

    //             $query->where(
    //                 'start_address',
    //                 $request
    //                     ->pickup_address
    //             );
    //         }


    //         $trips =
    //             $query->get();


    //         if ($trips->isEmpty()) {

    //             return [
    //                 'status' => false,
    //                 'message' =>
    //                     'No matching driver trip found.',
    //             ];
    //         }


    //         /*
    //         |--------------------------------------------------------------------------
    //         | Allocation Window - 4 Hours Before Trip
    //         |--------------------------------------------------------------------------
    //         |
    //         | Example:
    //         |
    //         | Trip Time = 18:00
    //         |
    //         | 13:50 -> Not Eligible
    //         | 14:00 -> Eligible
    //         | 15:00 -> Eligible
    //         | 17:50 -> Eligible
    //         | 18:00 -> Not Eligible
    //         |
    //         */

    //         $now =
    //             Carbon::now(
    //                 config('app.timezone')
    //             );


    //         $trips =
    //             $trips
    //                 ->filter(
    //                     function ($trip) use ($now) {

    //                         /*
    //                         * Create complete trip datetime
    //                         */

    //                         $tripDateTime =
    //                             Carbon::createFromFormat(
    //                                 'Y-m-d H:i:s',
    //                                 $trip->trip_date
    //                                 . ' '
    //                                 . $trip->departure_time,
    //                                 config('app.timezone')
    //                             );


    //                         /*
    //                         * Allocation starts 4 hours
    //                         * before trip departure.
    //                         */

    //                         $allocationStartTime =
    //                             $tripDateTime
    //                                 ->copy()
    //                                 ->subHours(4);


    //                         /*
    //                         * Eligible when:
    //                         *
    //                         * now >= trip time - 4 hours
    //                         *
    //                         * AND
    //                         *
    //                         * now < trip time
    //                         */

    //                         return
    //                             $now->greaterThanOrEqualTo(
    //                                 $allocationStartTime
    //                             )
    //                             &&
    //                             $now->lessThan(
    //                                 $tripDateTime
    //                             );
    //                     }
    //                 )
    //                 ->values();


    //         /*
    //         |--------------------------------------------------------------------------
    //         | No Trip Inside Allocation Window
    //         |--------------------------------------------------------------------------
    //         */

    //         if ($trips->isEmpty()) {

    //             return [
    //                 'status' => false,
    //                 'message' =>
    //                     'Matching trip found, but allocation will start only within 4 hours of trip time.',
    //             ];
    //         }


    //         /*
    //         |--------------------------------------------------------------------------
    //         | Candidate Ranking
    //         |--------------------------------------------------------------------------
    //         */

    //         $candidates = [];


    //         foreach (
    //             $trips as $trip
    //         ) {

    //             /*
    //              * Pending with trip_id means seat
    //              * is already temporarily reserved.
    //              */

    //             $filledSeats =
    //                 DB::table(
    //                     'trip_riders'
    //                 )

    //                 ->where(
    //                     'trip_id',
    //                     $trip->id
    //                 )

    //                 ->whereIn(
    //                     'allocation_status',
    //                     [
    //                         'pending',
    //                         'allocated',
    //                         'finalized',
    //                     ]
    //                 )

    //                 ->where(
    //                     'booking_status',
    //                     '!=',
    //                     'cancelled'
    //                 )

    //                 ->count();


    //             if (
    //                 $filledSeats >=
    //                 (int)
    //                 $trip
    //                     ->available_seats
    //             ) {

    //                 continue;
    //             }


    //             $pickupDistance =
    //                 $this
    //                     ->routeDistanceService
    //                     ->distanceFromPolyline(

    //                         (float)
    //                         $request
    //                             ->pickup_latitude,

    //                         (float)
    //                         $request
    //                             ->pickup_longitude,

    //                         $trip
    //                             ->route_polyline
    //                     );


    //             if (
    //                 !$pickupDistance[
    //                     'status'
    //                 ]
    //             ) {

    //                 continue;
    //             }


    //             $candidates[] = [

    //                 'trip_id' =>
    //                     (int)
    //                     $trip->id,

    //                 'pickup_distance' =>
    //                     (float)
    //                     $pickupDistance[
    //                         'distance_miles'
    //                     ],
    //             ];
    //         }


    //         if (empty($candidates)) {

    //             return [
    //                 'status' => false,
    //                 'message' =>
    //                     'No driver with available seats found.',
    //             ];
    //         }


    //         /*
    //         |--------------------------------------------------------------------------
    //         | Closest Route First
    //         |--------------------------------------------------------------------------
    //         */

    //         usort(
    //             $candidates,

    //             function (
    //                 array $a,
    //                 array $b
    //             ) {

    //                 return
    //                     $a[
    //                         'pickup_distance'
    //                     ]
    //                     <=>
    //                     $b[
    //                         'pickup_distance'
    //                     ];
    //             }
    //         );


    //         /*
    //         |--------------------------------------------------------------------------
    //         | Try Candidate Trips
    //         |--------------------------------------------------------------------------
    //         */

    //         foreach (
    //             $candidates
    //             as $candidate
    //         ) {

    //             DB::beginTransaction();


    //             try {

    //                 /*
    //                 |--------------------------------------------------------------------------
    //                 | Lock Driver Trip
    //                 |--------------------------------------------------------------------------
    //                 */

    //                 $trip =
    //                     DB::table('trips')

    //                         ->where(
    //                             'id',
    //                             $candidate[
    //                                 'trip_id'
    //                             ]
    //                         )

    //                         ->where(
    //                             'status',
    //                             'scheduled'
    //                         )

    //                         ->lockForUpdate()

    //                         ->first();


    //                 if (!$trip) {

    //                     DB::rollBack();

    //                     continue;
    //                 }


    //                 /*
    //                 |--------------------------------------------------------------------------
    //                 | Recheck Seats
    //                 |--------------------------------------------------------------------------
    //                 */

    //                 $filledSeats =
    //                     DB::table(
    //                         'trip_riders'
    //                     )

    //                     ->where(
    //                         'trip_id',
    //                         $trip->id
    //                     )

    //                     ->whereIn(
    //                         'allocation_status',
    //                         [
    //                             'pending',
    //                             'allocated',
    //                             'finalized',
    //                         ]
    //                     )

    //                     ->where(
    //                         'booking_status',
    //                         '!=',
    //                         'cancelled'
    //                     )

    //                     ->count();


    //                 if (
    //                     $filledSeats >=
    //                     (int)
    //                     $trip
    //                         ->available_seats
    //                 ) {

    //                     DB::rollBack();

    //                     continue;
    //                 }


    //                 /*
    //                 |--------------------------------------------------------------------------
    //                 | Lock Pending Rider Request
    //                 |--------------------------------------------------------------------------
    //                 */

    //                 $pendingRequest =
    //                     DB::table(
    //                         'trip_riders'
    //                     )

    //                     ->where(
    //                         'id',
    //                         $tripRiderId
    //                     )

    //                     ->where(
    //                         'allocation_status',
    //                         'pending'
    //                     )

    //                     ->whereNull(
    //                         'trip_id'
    //                     )

    //                     ->lockForUpdate()

    //                     ->first();


    //                 if (!$pendingRequest) {

    //                     DB::rollBack();

    //                     return [
    //                         'status' => false,
    //                         'message' =>
    //                             'Rider request already processed.',
    //                     ];
    //                 }


    //                 /*
    //                 |--------------------------------------------------------------------------
    //                 | Stop Order
    //                 |--------------------------------------------------------------------------
    //                 */

    //                 $lastStopOrder =
    //                     DB::table(
    //                         'trip_riders'
    //                     )

    //                     ->where(
    //                         'trip_id',
    //                         $trip->id
    //                     )

    //                     ->max(
    //                         'stop_order'
    //                     );


    //                 $stopOrder =
    //                     ((int)
    //                         $lastStopOrder
    //                     )
    //                     + 1;


    //                 /*
    //                 |--------------------------------------------------------------------------
    //                 | Assign Trip
    //                 |--------------------------------------------------------------------------
    //                 */

    //                 DB::table(
    //                     'trip_riders'
    //                 )

    //                 ->where(
    //                     'id',
    //                     $tripRiderId
    //                 )

    //                 ->update([

    //                     'trip_id' =>
    //                         $trip->id,

    //                     'stop_order' =>
    //                         $stopOrder,

    //                     'updated_at' =>
    //                         now(),
    //                 ]);


    //                 DB::commit();


    //                 /*
    //                 |--------------------------------------------------------------------------
    //                 | Calculate Distance + Fare
    //                 |--------------------------------------------------------------------------
    //                 */

    //                 $allocation =
    //                     $this
    //                         ->allocate(
    //                             $tripRiderId
    //                         );


    //                 if (
    //                     !$allocation[
    //                         'status'
    //                     ]
    //                 ) {

    //                     /*
    //                      * Reset rider request
    //                      * if Google/fare calculation fails.
    //                      */

    //                     DB::table(
    //                         'trip_riders'
    //                     )

    //                     ->where(
    //                         'id',
    //                         $tripRiderId
    //                     )

    //                     ->update([

    //                         'trip_id' =>
    //                             null,

    //                         'stop_order' =>
    //                             0,

    //                         'allocation_status' =>
    //                             'pending',

    //                         'allocated_at' =>
    //                             null,

    //                         'updated_at' =>
    //                             now(),
    //                     ]);


    //                     return $allocation;
    //                 }


    //                 return [

    //                     'status' =>
    //                         true,

    //                     'message' =>
    //                         'Rider allocated successfully.',

    //                     'trip_rider_id' =>
    //                         $tripRiderId,

    //                     'trip_id' =>
    //                         $allocation[
    //                             'trip_id'
    //                         ],

    //                     'driver_id' =>
    //                         $allocation[
    //                             'driver_id'
    //                         ],

    //                     'pickup_distance_from_route' =>
    //                         $allocation[
    //                             'pickup_distance_from_route'
    //                         ],

    //                     'rider_distance_miles' =>
    //                         $allocation[
    //                             'rider_distance_miles'
    //                         ],

    //                     'fare_level_no' =>
    //                         $allocation[
    //                             'fare_level_no'
    //                         ],

    //                     'fare_amount' =>
    //                         $allocation[
    //                             'fare_amount'
    //                         ],
    //                 ];


    //             } catch (Throwable $e) {

    //                 if (
    //                     DB::transactionLevel()
    //                     > 0
    //                 ) {

    //                     DB::rollBack();
    //                 }


    //                 Log::error(
    //                     'Candidate rider allocation failed',
    //                     [
    //                         'trip_rider_id' =>
    //                             $tripRiderId,

    //                         'trip_id' =>
    //                             $candidate[
    //                                 'trip_id'
    //                             ],

    //                         'message' =>
    //                             $e->getMessage(),
    //                     ]
    //                 );
    //             }
    //         }


    //         return [
    //             'status' => false,
    //             'message' =>
    //                 'No available driver could be allocated.',
    //         ];


    //     } catch (Throwable $e) {

    //         if (
    //             DB::transactionLevel()
    //             > 0
    //         ) {

    //             DB::rollBack();
    //         }


    //         Log::error(
    //             'Best trip allocation failed',
    //             [
    //                 'trip_rider_id' =>
    //                     $tripRiderId,

    //                 'message' =>
    //                     $e->getMessage(),
    //             ]
    //         );


    //         return [
    //             'status' => false,
    //             'message' =>
    //                 'Unable to allocate rider.',

    //             'error' =>
    //                 $e->getMessage(),
    //         ];
    //     }
    // }


    // send notification 

    private function sendPushNotification(
    $user,
    string $title,
    string $body,
    string $action = '',
    string $actionDestination = ''
    ): void {
        if (
            !$user ||
            empty($user->fcm_token)
        ) {
            return;
        }

        try {

            $firebase =
                new FirebaseNotificationController();

            $firebase->sendSingleNotification(
                $title,
                $body,
                '',
                $user->device_type ?? 'android',
                $action,
                $actionDestination,
                $user->fcm_token
            );

        } catch (\Throwable $e) {

            Log::error(
                'Push notification failed.',
                [
                    'user_id' =>
                        $user->id ?? null,

                    'message' =>
                        $e->getMessage(),
                ]
            );
        }
    }


    /*
|--------------------------------------------------------------------------
| Rider Auto Allocation Logic
|--------------------------------------------------------------------------
|
| This service automatically assigns a pending rider request
| to the most suitable scheduled driver trip.
|
| Allocation Flow:
|
| 1. Pending Rider Request
|    ---------------------------------------------------------------
|    Only rider requests with:
|
|    allocation_status = pending
|    trip_id = NULL
|
|    are considered for allocation.
|
|
| 2. Match Trip Date
|    ---------------------------------------------------------------
|    Driver trip date must be the same as the rider requested date.
|
|    Example:
|
|    Rider Date  : 2026-12-05
|    Driver Date : 2026-12-05
|
|    -> Match
|
|
| 3. Match Direction
|    ---------------------------------------------------------------
|    Rider and driver must be travelling in the same direction.
|
|    Supported directions:
|
|    home_to_work
|    work_to_home
|
|    Example:
|
|    Rider  : home_to_work
|    Driver : home_to_work
|
|    -> Match
|
|
| 4. Match Shift / Departure Time
|    ---------------------------------------------------------------
|
|    HOME -> WORK
|    Rider shift_start_time must match driver departure_time.
|
|    WORK -> HOME
|    Rider shift_end_time must match driver departure_time.
|
|    Example:
|
|    Rider requested time : 08:00
|    Driver departure      : 08:00
|
|    -> Match
|
|
| 5. Match Workplace
|    ---------------------------------------------------------------
|
|    HOME -> WORK:
|
|    Driver destination_address must match
|    rider dropoff_address.
|
|    WORK -> HOME:
|
|    Driver start_address must match
|    rider pickup_address.
|
|
| 6. Driver Trip Must Be Scheduled
|    ---------------------------------------------------------------
|
|    Only trips with:
|
|    status = scheduled
|
|    are considered.
|
|
| 7. Driver Route Polyline Must Exist
|    ---------------------------------------------------------------
|
|    Each driver trip contains a Google encoded route polyline.
|
|    The polyline represents the full road path followed by
|    the driver from start location to destination.
|
|    Example:
|
|    Driver Home
|        |
|        |
|    Main Road
|        |
|        |
|    Highway
|        |
|        |
|    Workplace
|
|    Google converts this route into an encoded polyline string.
|
|
| 8. Allocation Window
|    ---------------------------------------------------------------
|
|    Rider allocation starts only within 4 hours before
|    the driver's departure time.
|
|    Example:
|
|    Driver departure = 18:00
|
|    13:50 -> Not eligible yet
|    14:00 -> Allocation can start
|    15:00 -> Eligible
|    17:50 -> Eligible
|    18:00 -> No longer eligible
|
|    Condition:
|
|    current_time >= departure_time - 4 hours
|    AND
|    current_time < departure_time
|
|
| 9. Check Available Seats
|    ---------------------------------------------------------------
|
|    The system counts all active rider allocations for the trip.
|
|    Active allocations include:
|
|    pending
|    allocated
|    finalized
|
|    Cancelled bookings are ignored.
|
|    If filled seats >= available seats,
|    that driver trip is skipped.
|
|
| 10. Calculate Rider Pickup Distance From Driver Route
|     --------------------------------------------------------------
|
|     The rider pickup latitude / longitude is compared against
|     the driver's route polyline.
|
|     RouteDistanceService calculates the minimum distance
|     between the rider pickup point and any point on the
|     driver's route.
|
|     Example:
|
|     Driver A route distance from rider pickup = 0.40 miles
|     Driver B route distance from rider pickup = 0.15 miles
|     Driver C route distance from rider pickup = 1.20 miles
|
|
| 11. Maximum Allowed Pickup Distance
|     --------------------------------------------------------------
|
|     A rider should only be allocated if the pickup point is
|     reasonably close to the driver's existing route.
|
|     Example maximum distance:
|
|     MAX_PICKUP_DISTANCE_MILES = 1.00
|
|     Driver A = 0.40 miles -> Eligible
|     Driver B = 0.90 miles -> Eligible
|     Driver C = 1.20 miles -> Rejected
|     Driver D = 3.00 miles -> Rejected
|
|     This prevents the system from assigning a driver who would
|     need to travel too far away from the original route.
|
|
| 12. Select Closest Driver Route
|     --------------------------------------------------------------
|
|     All valid driver candidates are sorted by:
|
|     pickup_distance_from_route ASC
|
|     The driver whose route is closest to the rider pickup
|     location is selected first.
|
|     Example:
|
|     Driver A = 0.40 miles
|     Driver B = 0.15 miles
|
|     Selected Driver = Driver B
|
|
| 13. Recheck Inside Database Transaction
|     --------------------------------------------------------------
|
|     Before final assignment the system locks the driver trip
|     and rider request using lockForUpdate().
|
|     It rechecks:
|
|     - Trip is still scheduled
|     - Departure time still matches
|     - Seat is still available
|     - Rider is still pending
|     - Rider is still not assigned to another trip
|
|     This prevents duplicate allocation and seat race conditions.
|
|
| 14. Assign Driver Trip To Rider
|     --------------------------------------------------------------
|
|     After successful validation:
|
|     trip_riders.trip_id = selected driver trip id
|
|     The system also calculates stop_order for the rider.
|
|
| 15. Calculate Actual Rider Travel Distance
|     --------------------------------------------------------------
|
|     Pickup distance from driver route is NOT used for fare.
|
|     Fare distance is calculated separately using:
|
|     Rider Pickup -> Rider Dropoff
|
|     DriverRouteService calls Google Routes API using:
|
|     pickup_latitude
|     pickup_longitude
|     dropoff_latitude
|     dropoff_longitude
|
|     It returns:
|
|     distance_miles
|     duration_minutes
|
|
| 16. Calculate Rider Fare
|     --------------------------------------------------------------
|
|     The actual rider route distance is passed to:
|
|     FareCalculationService::calculate()
|
|     Fare formula:
|
|     Fare =
|     Base Price +
|     (Rider Distance × Price Per Mile)
|
|     The fare level is selected based on rider distance.
|
|
| 17. Complete Allocation
|     --------------------------------------------------------------
|
|     After successful route and fare calculation:
|
|     allocation_status = allocated
|     allocation_type   = auto
|     allocated_at      = current timestamp
|
|     The following values are also stored:
|
|     distance_miles
|     pickup_distance_from_route
|     fare_amount
|     fare_level_no
|     fare_base_price
|     fare_price_per_mile
|
|
| Final Allocation Flow
| ------------------------------------------------------------------
|
| Pending Rider
|      ↓
| Same Date
|      ↓
| Same Direction
|      ↓
| Same Shift / Departure Time
|      ↓
| Same Workplace
|      ↓
| Scheduled Driver Trip
|      ↓
| Inside 4-Hour Allocation Window
|      ↓
| Seat Available
|      ↓
| Calculate Pickup Distance From Driver Polyline
|      ↓
| Pickup Distance <= Maximum Allowed Distance
|      ↓
| Sort By Closest Driver Route
|      ↓
| Lock Trip + Recheck Availability
|      ↓
| Assign trip_id
|      ↓
| Calculate Rider Pickup -> Dropoff Distance
|      ↓
| Calculate Fare
|      ↓
| allocation_status = allocated
|
*/




    public function allocateBestTrip(
    int $tripRiderId
    ): array {

        try {

            /*
            |--------------------------------------------------------------------------
            | Pending Rider Request
            |--------------------------------------------------------------------------
            */

            $request =
                DB::table(
                    'trip_riders'
                )

                ->where(
                    'id',
                    $tripRiderId
                )

                ->where(
                    'allocation_status',
                    'pending'
                )

                ->whereNull(
                    'trip_id'
                )

                ->first();


            if (!$request) {

                return [
                    'status' => false,
                    'message' =>
                        'Pending rider request not found.',
                ];
            }


            if (
                !$request->requested_trip_date
                ||
                !$request->requested_direction
            ) {

                return [
                    'status' => false,
                    'message' =>
                        'Trip date or direction missing.',
                ];
            }


            /*
            |--------------------------------------------------------------------------
            | Requested Trip UTC Required
            |--------------------------------------------------------------------------
            */

            if (
                empty(
                    $request->requested_trip_utc
                )
            ) {

                return [
                    'status' => false,
                    'message' =>
                        'Requested trip UTC time is missing.',
                ];
            }


            /*
            |--------------------------------------------------------------------------
            | Requested Rider Shift Time
            |--------------------------------------------------------------------------
            |
            | HOME -> WORK
            | shift_start_time
            |
            | WORK -> HOME
            | shift_end_time
            |
            */

            $requestedTime =
                null;


            if (
                $request->requested_direction
                === 'home_to_work'
            ) {

                $requestedTime =
                    $request->shift_start_time
                    ?? null;


                if (!$requestedTime) {

                    return [
                        'status' => false,
                        'message' =>
                            'Shift start time is required for Home to Work ride.',
                    ];
                }


            } elseif (
                $request->requested_direction
                === 'work_to_home'
            ) {

                $requestedTime =
                    $request->shift_end_time
                    ?? null;


                if (!$requestedTime) {

                    return [
                        'status' => false,
                        'message' =>
                            'Shift end time is required for Work to Home ride.',
                    ];
                }


            } else {

                return [
                    'status' => false,
                    'message' =>
                        'Invalid rider trip direction.',
                ];
            }


            /*
            |--------------------------------------------------------------------------
            | Normalize Requested Time
            |--------------------------------------------------------------------------
            */

            $requestedTime =
                Carbon::parse(
                    $requestedTime
                )
                ->format(
                    'H:i:s'
                );


            /*
            |--------------------------------------------------------------------------
            | Normalize Requested UTC
            |--------------------------------------------------------------------------
            */

            $requestedTripUtc =
                Carbon::parse(
                    $request->requested_trip_utc,
                    config('app.timezone')
                )
                ->format(
                    'Y-m-d H:i:s'
                );


            /*
            |--------------------------------------------------------------------------
            | Candidate Trips
            |--------------------------------------------------------------------------
            |
            | Match:
            |
            | 1. Same UTC departure
            | 2. Same direction
            | 3. Same workplace
            | 4. Scheduled trip
            | 5. Inside 4-hour window
            | 6. Seat available
            | 7. Closest driver route
            |
            | State / City NOT matched here.
            |
            */

            $query =
                DB::table(
                    'trips'
                )

                /*
                |--------------------------------------------------------------------------
                | NEW: Match UTC Trip Date + Time
                |--------------------------------------------------------------------------
                */

                ->where(
                    'departure_utc',
                    $requestedTripUtc
                )

                ->where(
                    'direction',
                    $request
                        ->requested_direction
                )

                ->where(
                    'status',
                    'scheduled'
                )

                ->whereNotNull(
                    'departure_utc'
                )

                ->whereNotNull(
                    'route_polyline'
                )

                /*
                |--------------------------------------------------------------------------
                | Exclude Drivers Blocked By Rider
                |--------------------------------------------------------------------------
                */

                ->whereNotExists(
                    function ($query) use ($request) {

                        $query
                            ->select(
                                DB::raw(1)
                            )

                            ->from(
                                'rider_blocked_drivers as rbd'
                            )

                            ->whereColumn(
                                'rbd.driver_id',
                                'trips.driver_id'
                            )

                            ->where(
                                'rbd.rider_id',
                                $request->rider_id
                            );
                    }
                );


            /*
            |--------------------------------------------------------------------------
            | Same Workplace
            |--------------------------------------------------------------------------
            */

            if (
                $request
                    ->requested_direction
                === 'home_to_work'
            ) {

                /*
                * Driver destination
                * must match rider dropoff workplace.
                */

                $query->where(
                    'destination_address',
                    $request
                        ->dropoff_address
                );


            } elseif (
                $request
                    ->requested_direction
                === 'work_to_home'
            ) {

                /*
                * Driver start workplace
                * must match rider pickup workplace.
                */

                $query->where(
                    'start_address',
                    $request
                        ->pickup_address
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Get Candidate Trips
            |--------------------------------------------------------------------------
            */

            $trips =
                $query->get();


            if (
                $trips->isEmpty()
            ) {

                return [
                    'status' => false,

                    'message' =>
                        'No matching driver trip found for selected date, direction and shift time.',

                    'data' => [

                        'requested_trip_date' =>
                            $request
                                ->requested_trip_date,

                        'requested_direction' =>
                            $request
                                ->requested_direction,

                        'requested_time' =>
                            $requestedTime,
                    ],
                ];
            }


            /*
            |--------------------------------------------------------------------------
            | Allocation Window - 4 Hours Before Trip
            |--------------------------------------------------------------------------
            |
            | Example:
            |
            | Driver departure UTC = 10:30
            |
            | 06:29 -> Not Eligible
            | 06:30 -> Eligible
            | 07:30 -> Eligible
            | 10:29 -> Eligible
            | 10:30 -> Not Eligible
            |
            */

            $now =
                Carbon::now(
                    config('app.timezone')
                );


            $trips =
                $trips

                ->filter(
                    function ($trip) use ($now) {

                        /*
                        |--------------------------------------------------------------------------
                        | Departure UTC Required
                        |--------------------------------------------------------------------------
                        */

                        if (
                            empty(
                                $trip->departure_utc
                            )
                        ) {

                            return false;
                        }


                        /*
                        |--------------------------------------------------------------------------
                        | Driver Departure UTC
                        |--------------------------------------------------------------------------
                        */

                        $tripDateTime =
                            Carbon::parse(
                                $trip->departure_utc,
                                config('app.timezone')
                            );


                        /*
                        * Allocation starts
                        * 4 hours before departure.
                        */

                        $allocationStartTime =
                            $tripDateTime
                                ->copy()
                                ->subHours(4);


                        /*
                        * Eligible:
                        *
                        * now >= departure UTC - 4 hours
                        *
                        * AND
                        *
                        * now < departure UTC
                        */

                        return
                            $now
                                ->greaterThanOrEqualTo(
                                    $allocationStartTime
                                )
                            &&
                            $now
                                ->lessThan(
                                    $tripDateTime
                                );
                    }
                )

                ->values();


            /*
            |--------------------------------------------------------------------------
            | No Trip Inside Allocation Window
            |--------------------------------------------------------------------------
            */

            if (
                $trips->isEmpty()
            ) {

                return [
                    'status' => false,

                    'message' =>
                        'Matching trip found, but allocation will start only within 4 hours of trip time.',
                ];
            }


            /*
            |--------------------------------------------------------------------------
            | Candidate Ranking
            |--------------------------------------------------------------------------
            */

            $candidates =
                [];


            foreach (
                $trips as $trip
            ) {

                /*
                |--------------------------------------------------------------------------
                | Seat Availability
                |--------------------------------------------------------------------------
                */

                $filledSeats =
                    DB::table(
                        'trip_riders'
                    )

                    ->where(
                        'trip_id',
                        $trip->id
                    )

                    ->whereIn(
                        'allocation_status',
                        [
                            'pending',
                            'allocated',
                            'finalized',
                        ]
                    )

                    ->where(
                        'booking_status',
                        '!=',
                        'cancelled'
                    )

                    ->count();


                if (
                    $filledSeats
                    >=
                    (int)
                    $trip
                        ->available_seats
                ) {

                    continue;
                }


                /*
                |--------------------------------------------------------------------------
                | Rider Pickup Distance From Driver Route
                |--------------------------------------------------------------------------
                */

                $pickupDistance =
                    $this
                        ->routeDistanceService
                        ->distanceFromPolyline(

                            (float)
                            $request
                                ->pickup_latitude,

                            (float)
                            $request
                                ->pickup_longitude,

                            $trip
                                ->route_polyline
                        );


                if (
                    !$pickupDistance[
                        'status'
                    ]
                ) {

                    continue;
                }


                /*
                |--------------------------------------------------------------------------
                | Maximum Allowed Pickup Distance From Driver Route
                |--------------------------------------------------------------------------
                */

                $maxPickupDistance =
                    (float)
                    config(
                        'ridude.max_pickup_distance_miles',
                        1
                    );


                if (
                    (float)
                    $pickupDistance[
                        'distance_miles'
                    ]
                    >
                    $maxPickupDistance
                ) {

                    continue;
                }


                /*
                |--------------------------------------------------------------------------
                | Add Candidate
                |--------------------------------------------------------------------------
                */

                $candidates[] = [

                    'trip_id' =>
                        (int)
                        $trip->id,

                    'pickup_distance' =>
                        (float)
                        $pickupDistance[
                            'distance_miles'
                        ],
                ];
            }


            /*
            |--------------------------------------------------------------------------
            | No Available Candidate
            |--------------------------------------------------------------------------
            */

            if (
                empty(
                    $candidates
                )
            ) {

                return [
                    'status' => false,

                    'message' =>
                        'No driver with available seats found.',
                ];
            }


            /*
            |--------------------------------------------------------------------------
            | Closest Route First
            |--------------------------------------------------------------------------
            */

            usort(
                $candidates,

                function (
                    array $a,
                    array $b
                ) {

                    return
                        $a[
                            'pickup_distance'
                        ]
                        <=>
                        $b[
                            'pickup_distance'
                        ];
                }
            );


            /*
            |--------------------------------------------------------------------------
            | Try Candidate Trips
            |--------------------------------------------------------------------------
            */

            foreach (
                $candidates
                as $candidate
            ) {

                DB::beginTransaction();


                try {

                    /*
                    |--------------------------------------------------------------------------
                    | Lock Driver Trip
                    |--------------------------------------------------------------------------
                    */

                    $trip =
                        DB::table(
                            'trips'
                        )

                        ->where(
                            'id',
                            $candidate[
                                'trip_id'
                            ]
                        )

                        ->where(
                            'status',
                            'scheduled'
                        )

                        ->lockForUpdate()

                        ->first();


                    if (!$trip) {

                        DB::rollBack();

                        continue;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Recheck Rider Blocked Driver
                    |--------------------------------------------------------------------------
                    */

                    $driverBlocked =
                        DB::table(
                            'rider_blocked_drivers'
                        )

                        ->where(
                            'rider_id',
                            $request->rider_id
                        )

                        ->where(
                            'driver_id',
                            $trip->driver_id
                        )

                        ->exists();


                    if ($driverBlocked) {

                        DB::rollBack();

                        continue;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Recheck Trip UTC Time
                    |--------------------------------------------------------------------------
                    |
                    | Driver departure_utc must still match
                    | rider requested_trip_utc.
                    |
                    */

                    if (
                        empty(
                            $trip->departure_utc
                        )
                    ) {

                        DB::rollBack();

                        continue;
                    }


                    $tripDepartureUtc =
                        Carbon::parse(
                            $trip->departure_utc,
                            config('app.timezone')
                        )
                        ->format(
                            'Y-m-d H:i:s'
                        );


                    if (
                        $tripDepartureUtc
                        !==
                        $requestedTripUtc
                    ) {

                        DB::rollBack();

                        continue;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Recheck 4 Hour Allocation Window
                    |--------------------------------------------------------------------------
                    |
                    | This is rechecked after locking the trip.
                    |
                    */

                    $lockedTripDateTime =
                        Carbon::parse(
                            $trip->departure_utc,
                            config('app.timezone')
                        );


                    $lockedAllocationStart =
                        $lockedTripDateTime
                            ->copy()
                            ->subHours(4);


                    $lockedNow =
                        Carbon::now(
                            config('app.timezone')
                        );


                    if (
                        $lockedNow->lt(
                            $lockedAllocationStart
                        )
                        ||
                        $lockedNow->gte(
                            $lockedTripDateTime
                        )
                    ) {

                        DB::rollBack();

                        continue;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Recheck Seats
                    |--------------------------------------------------------------------------
                    */

                    $filledSeats =
                        DB::table(
                            'trip_riders'
                        )

                        ->where(
                            'trip_id',
                            $trip->id
                        )

                        ->whereIn(
                            'allocation_status',
                            [
                                'pending',
                                'allocated',
                                'finalized',
                            ]
                        )

                        ->where(
                            'booking_status',
                            '!=',
                            'cancelled'
                        )

                        ->count();


                    if (
                        $filledSeats
                        >=
                        (int)
                        $trip
                            ->available_seats
                    ) {

                        DB::rollBack();

                        continue;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Lock Pending Rider Request
                    |--------------------------------------------------------------------------
                    */

                    $pendingRequest =
                        DB::table(
                            'trip_riders'
                        )

                        ->where(
                            'id',
                            $tripRiderId
                        )

                        ->where(
                            'allocation_status',
                            'pending'
                        )

                        ->whereNull(
                            'trip_id'
                        )

                        ->lockForUpdate()

                        ->first();


                    if (!$pendingRequest) {

                        DB::rollBack();


                        return [
                            'status' => false,

                            'message' =>
                                'Rider request already processed.',
                        ];
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Recheck Rider Requested UTC
                    |--------------------------------------------------------------------------
                    */

                    if (
                        empty(
                            $pendingRequest
                                ->requested_trip_utc
                        )
                    ) {

                        DB::rollBack();


                        return [
                            'status' => false,

                            'message' =>
                                'Rider requested UTC trip time not found.',
                        ];
                    }


                    $lockedRequestedTripUtc =
                        Carbon::parse(
                            $pendingRequest
                                ->requested_trip_utc,
                            config('app.timezone')
                        )
                        ->format(
                            'Y-m-d H:i:s'
                        );


                    if (
                        $lockedRequestedTripUtc
                        !==
                        $tripDepartureUtc
                    ) {

                        DB::rollBack();

                        continue;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Recheck Direction
                    |--------------------------------------------------------------------------
                    */

                    if (
                        $pendingRequest
                            ->requested_direction
                        !==
                        $trip->direction
                    ) {

                        DB::rollBack();

                        continue;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Stop Order
                    |--------------------------------------------------------------------------
                    */

                    $lastStopOrder =
                        DB::table(
                            'trip_riders'
                        )

                        ->where(
                            'trip_id',
                            $trip->id
                        )

                        ->max(
                            'stop_order'
                        );


                    $stopOrder =
                        ((int)
                            $lastStopOrder
                        )
                        + 1;


                    /*
                    |--------------------------------------------------------------------------
                    | Assign Trip
                    |--------------------------------------------------------------------------
                    */

                    DB::table(
                        'trip_riders'
                    )

                    ->where(
                        'id',
                        $tripRiderId
                    )

                    ->update([

                        'trip_id' =>
                            $trip->id,

                        'stop_order' =>
                            $stopOrder,

                        'updated_at' =>
                            now(),
                    ]);


                    DB::commit();


                    /*
                    |--------------------------------------------------------------------------
                    | Calculate Distance + Fare
                    |--------------------------------------------------------------------------
                    */

                    $allocation =
                        $this
                            ->allocate(
                                $tripRiderId
                            );


                    /*
                    |--------------------------------------------------------------------------
                    | Allocation / Fare Failed
                    |--------------------------------------------------------------------------
                    */

                    if (
                        !$allocation[
                            'status'
                        ]
                    ) {

                        /*
                        * Reset request if Google
                        * route/fare calculation fails.
                        */

                        DB::table(
                            'trip_riders'
                        )

                        ->where(
                            'id',
                            $tripRiderId
                        )

                        ->update([

                            'trip_id' =>
                                null,

                            'stop_order' =>
                                0,

                            'allocation_status' =>
                                'pending',

                            'allocated_at' =>
                                null,

                            'updated_at' =>
                                now(),
                        ]);


                        return
                            $allocation;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Send Allocation Notifications
                    |--------------------------------------------------------------------------
                    */

                    $rider =
                        DB::table('users')
                            ->where(
                                'id',
                                $request->rider_id
                            )
                            ->first();


                    $driver =
                        DB::table('users')
                            ->where(
                                'id',
                                $allocation['driver_id']
                            )
                            ->first();


                    $this->sendPushNotification(
                        $rider,
                        'Driver Assigned',
                        'A driver has been assigned to your ride.',
                        'ride_detail',
                        (string) $tripRiderId
                    );


                    $this->sendPushNotification(
                        $driver,
                        'New Rider Assigned',
                        'A rider has been assigned to your trip.',
                        'trip_detail',
                        (string) $allocation['trip_id']
                    );


                    /*
                    |--------------------------------------------------------------------------
                    | Success
                    |--------------------------------------------------------------------------
                    */

                    return [

                        'status' =>
                            true,

                        'message' =>
                            'Rider allocated successfully.',

                        'trip_rider_id' =>
                            $tripRiderId,

                        'trip_id' =>
                            $allocation[
                                'trip_id'
                            ],

                        'driver_id' =>
                            $allocation[
                                'driver_id'
                            ],

                        'requested_direction' =>
                            $request
                                ->requested_direction,

                        'requested_time' =>
                            $requestedTime,

                        'pickup_distance_from_route' =>
                            $allocation[
                                'pickup_distance_from_route'
                            ],

                        'rider_distance_miles' =>
                            $allocation[
                                'rider_distance_miles'
                            ],

                        'fare_level_no' =>
                            $allocation[
                                'fare_level_no'
                            ],

                        'fare_amount' =>
                            $allocation[
                                'fare_amount'
                            ],
                    ];


                } catch (Throwable $e) {

                    if (
                        DB::transactionLevel()
                        > 0
                    ) {

                        DB::rollBack();
                    }


                    Log::error(
                        'Candidate rider allocation failed',
                        [
                            'trip_rider_id' =>
                                $tripRiderId,

                            'trip_id' =>
                                $candidate[
                                    'trip_id'
                                ],

                            'requested_direction' =>
                                $request
                                    ->requested_direction
                                ?? null,

                            'requested_time' =>
                                $requestedTime
                                ?? null,

                            'requested_trip_utc' =>
                                $request
                                    ->requested_trip_utc
                                ?? null,

                            'message' =>
                                $e->getMessage(),

                            'file' =>
                                $e->getFile(),

                            'line' =>
                                $e->getLine(),
                        ]
                    );
                }
            }


            /*
            |--------------------------------------------------------------------------
            | No Driver Allocated
            |--------------------------------------------------------------------------
            */

            return [
                'status' => false,

                'message' =>
                    'No available driver could be allocated.',
            ];


        } catch (Throwable $e) {

            if (
                DB::transactionLevel()
                > 0
            ) {

                DB::rollBack();
            }


            Log::error(
                'Best trip allocation failed',
                [
                    'trip_rider_id' =>
                        $tripRiderId,

                    'message' =>
                        $e->getMessage(),

                    'file' =>
                        $e->getFile(),

                    'line' =>
                        $e->getLine(),
                ]
            );


            return [
                'status' => false,

                'message' =>
                    'Unable to allocate rider.',

                'error' =>
                    $e->getMessage(),
            ];
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Calculate Rider Distance + Fare
    |--------------------------------------------------------------------------
    */

    public function allocate(
        int $tripRiderId
    ): array {

        try {

            $tripRider =
                DB::table(
                    'trip_riders as tr'
                )

                ->join(
                    'trips as t',
                    't.id',
                    '=',
                    'tr.trip_id'
                )

                ->where(
                    'tr.id',
                    $tripRiderId
                )

                ->select(

                    'tr.*',

                    't.id as driver_trip_id',

                    't.driver_id',

                    't.estimated_distance as driver_route_distance',

                    't.estimated_duration_minutes as driver_route_duration',

                    't.route_polyline'
                )

                ->first();


            if (!$tripRider) {

                return [
                    'status' => false,
                    'message' =>
                        'Trip rider not found.',
                ];
            }


            if (
                $tripRider
                    ->pickup_latitude
                === null
                ||
                $tripRider
                    ->pickup_longitude
                === null
                ||
                $tripRider
                    ->dropoff_latitude
                === null
                ||
                $tripRider
                    ->dropoff_longitude
                === null
            ) {

                return [
                    'status' => false,
                    'message' =>
                        'Rider pickup/dropoff coordinates not found.',
                ];
            }


            if (
                empty(
                    $tripRider
                        ->route_polyline
                )
            ) {

                return [
                    'status' => false,
                    'message' =>
                        'Driver route polyline not found.',
                ];
            }


            /*
            |--------------------------------------------------------------------------
            | Pickup Distance From Driver Route
            |--------------------------------------------------------------------------
            */

            $pickupRouteDistance =
                $this
                    ->routeDistanceService
                    ->distanceFromPolyline(

                        (float)
                        $tripRider
                            ->pickup_latitude,

                        (float)
                        $tripRider
                            ->pickup_longitude,

                        $tripRider
                            ->route_polyline
                    );


            if (
                !$pickupRouteDistance[
                    'status'
                ]
            ) {

                return
                    $pickupRouteDistance;
            }


            /*
            |--------------------------------------------------------------------------
            | Rider Pickup -> Dropoff Google Route
            |--------------------------------------------------------------------------
            */

            $riderRoute =
                $this
                    ->routeService
                    ->calculate(

                        (float)
                        $tripRider
                            ->pickup_latitude,

                        (float)
                        $tripRider
                            ->pickup_longitude,

                        (float)
                        $tripRider
                            ->dropoff_latitude,

                        (float)
                        $tripRider
                            ->dropoff_longitude
                    );


            if (
                !$riderRoute[
                    'status'
                ]
            ) {

                return $riderRoute;
            }


            /*
            |--------------------------------------------------------------------------
            | Fare
            |--------------------------------------------------------------------------
            */

            $fare =
                $this
                    ->fareService
                    ->calculate(

                        (float)
                        $riderRoute[
                            'distance_miles'
                        ]
                    );


            if (
                !$fare[
                    'status'
                ]
            ) {

                return $fare;
            }


            /*
            |--------------------------------------------------------------------------
            | Update Rider Allocation
            |--------------------------------------------------------------------------
            */

            DB::table(
                'trip_riders'
            )

            ->where(
                'id',
                $tripRiderId
            )

            ->update([

                'distance_miles' =>
                    $fare[
                        'distance_miles'
                    ],

                'pickup_distance_from_route' =>
                    $pickupRouteDistance[
                        'distance_miles'
                    ],

                'fare_amount' =>
                    $fare[
                        'fare_amount'
                    ],

                'fare_level_no' =>
                    $fare[
                        'level_no'
                    ],

                'fare_base_price' =>
                    $fare[
                        'base_price'
                    ],

                'fare_price_per_mile' =>
                    $fare[
                        'price_per_mile'
                    ],

                'allocation_status' =>
                    'allocated',

                'allocation_type' =>
                    'auto',

                'allocated_at' =>
                    now(),

                'updated_at' =>
                    now(),
            ]);


            return [

                'status' =>
                    true,

                'message' =>
                    'Rider allocation calculated successfully.',

                'trip_rider_id' =>
                    $tripRiderId,

                'trip_id' =>
                    $tripRider
                        ->driver_trip_id,

                'driver_id' =>
                    $tripRider
                        ->driver_id,

                'driver_route_distance_miles' =>
                    $tripRider
                        ->driver_route_distance,

                'pickup_distance_from_route' =>
                    $pickupRouteDistance[
                        'distance_miles'
                    ],

                'rider_distance_miles' =>
                    $fare[
                        'distance_miles'
                    ],

                'rider_duration_minutes' =>
                    $riderRoute[
                        'duration_minutes'
                    ]
                    ?? null,

                'fare_level_no' =>
                    $fare[
                        'level_no'
                    ],

                'fare_level_name' =>
                    $fare[
                        'level_name'
                    ],

                'base_price' =>
                    $fare[
                        'base_price'
                    ],

                'price_per_mile' =>
                    $fare[
                        'price_per_mile'
                    ],

                'fare_amount' =>
                    $fare[
                        'fare_amount'
                    ],
            ];


        } catch (Throwable $e) {

            Log::error(
                'Rider allocation calculation failed',
                [
                    'trip_rider_id' =>
                        $tripRiderId,

                    'message' =>
                        $e->getMessage(),
                ]
            );


            return [
                'status' => false,

                'message' =>
                    'Rider allocation calculation failed.',

                'error' =>
                    $e->getMessage(),
            ];
        }
    }
}