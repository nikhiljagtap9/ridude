<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use App\Http\Controllers\FirebaseNotificationController;

class RiderTripController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Submit Ride Request
    |--------------------------------------------------------------------------
    */

    // public function requestRide(
    //     Request $request
    // ) {
    //     try {

    //         $user =
    //             $request->user();


    //         $request->validate([

    //             'trip_date' => [
    //                 'required',
    //                 'date',
    //                 'after_or_equal:today',
    //             ],

    //             'direction' => [
    //                 'required',
    //                 'in:home_to_work,work_to_home,both',
    //             ],

    //             'state_id' => [
    //                 'required',
    //                 'integer',
    //                 'exists:states,id',
    //             ],

    //             'city_id' => [
    //                 'required',
    //                 'integer',
    //                 'exists:cities,id',
    //             ],

    //             'shift_start_time' => [
    //                 'nullable',
    //                 'required_if:direction,home_to_work,both',
    //                 'date_format:H:i',
    //             ],

    //             'shift_end_time' => [
    //                 'nullable',
    //                 'required_if:direction,work_to_home,both',
    //                 'date_format:H:i',
    //             ],

    //             'pickup_address' => [
    //                 'required',
    //                 'string',
    //                 'max:255',
    //             ],

    //             'pickup_latitude' => [
    //                 'required',
    //                 'numeric',
    //                 'between:-90,90',
    //             ],

    //             'pickup_longitude' => [
    //                 'required',
    //                 'numeric',
    //                 'between:-180,180',
    //             ],

    //             'dropoff_address' => [
    //                 'required',
    //                 'string',
    //                 'max:255',
    //             ],

    //             'dropoff_latitude' => [
    //                 'required',
    //                 'numeric',
    //                 'between:-90,90',
    //             ],

    //             'dropoff_longitude' => [
    //                 'required',
    //                 'numeric',
    //                 'between:-180,180',
    //             ],
    //         ]);


    //         /*
    //           Selected city does not belong to selected state.   
    //         */

    //         $cityExists =
    //             DB::table('cities')

    //             ->where(
    //                 'id',
    //                 $request->city_id
    //             )

    //             ->where(
    //                 'state_id',
    //                 $request->state_id
    //             )

    //             ->exists();


    //         if (!$cityExists) {

    //             return response()->json([
    //                 'status' => false,
    //                 'message' =>
    //                     'Selected city does not belong to selected state.'
    //             ], 422);
    //         }


    //         /*
    //         |--------------------------------------------------------------------------
    //         | Duplicate Request
    //         |--------------------------------------------------------------------------
    //         */

    //         $existing =
    //             DB::table(
    //                 'trip_riders'
    //             )

    //             ->where(
    //                 'rider_id',
    //                 $user->id
    //             )

    //             ->where(
    //                 'requested_trip_date',
    //                 $request->trip_date
    //             )

    //             ->where(
    //                 'requested_direction',
    //                 $request->direction
    //             )

    //             ->whereIn(
    //                 'allocation_status',
    //                 [
    //                     'pending',
    //                     'allocated',
    //                     'finalized',
    //                 ]
    //             )

    //             ->where(
    //                 'booking_status',
    //                 '!=',
    //                 'cancelled'
    //             )

    //             ->exists();


    //         if ($existing) {

    //             return response()->json([
    //                 'status' => false,

    //                 'message' =>
    //                     'You already have a ride request for this date and direction.',
    //             ], 422);
    //         }


    //         /*
    //         |--------------------------------------------------------------------------
    //         | Create Pending Request
    //         |--------------------------------------------------------------------------
    //         */

    //         $tripRiderId =
    //             DB::table(
    //                 'trip_riders'
    //             )
    //             ->insertGetId([

    //                 'trip_id' =>
    //                     null,

    //                 'rider_id' =>
    //                     $user->id,

    //                 'state_id' =>
    //                     $request->state_id,

    //                 'city_id' =>
    //                     $request->city_id,    

    //                 'requested_trip_date' =>
    //                     $request->trip_date,

    //                 'requested_direction' =>
    //                     $request->direction,

    //                 'shift_start_time' =>
    //                     in_array(
    //                         $request->direction,
    //                         [
    //                             'home_to_work',
    //                             'both',
    //                         ],
    //                         true
    //                     )
    //                         ? $request->shift_start_time
    //                         : null,

    //                 'shift_end_time' =>
    //                     in_array(
    //                         $request->direction,
    //                         [
    //                             'work_to_home',
    //                             'both',
    //                         ],
    //                         true
    //                     )
    //                         ? $request->shift_end_time
    //                         : null,    

    //                 'pickup_address' =>
    //                     $request->pickup_address,

    //                 'pickup_latitude' =>
    //                     $request->pickup_latitude,

    //                 'pickup_longitude' =>
    //                     $request->pickup_longitude,

    //                 'dropoff_address' =>
    //                     $request->dropoff_address,

    //                 'dropoff_latitude' =>
    //                     $request->dropoff_latitude,

    //                 'dropoff_longitude' =>
    //                     $request->dropoff_longitude,

    //                 'stop_order' =>
    //                     0,

    //                 'booking_status' =>
    //                     'confirmed',

    //                 'ride_status' =>
    //                     'waiting',

    //                 'fare_amount' =>
    //                     0,

    //                 'allocation_status' =>
    //                     'pending',

    //                 'allocation_type' =>
    //                     'auto',

    //                 'allocated_at' =>
    //                     null,

    //                 'created_at' =>
    //                     now(),

    //                 'updated_at' =>
    //                     now(),
    //             ]);


    //         return response()->json([
    //             'status' => true,

    //             'message' =>
    //                 'Ride request submitted successfully.',

    //             'data' => [

    //                 'trip_rider_id' =>
    //                     $tripRiderId,

    //                 'allocation_status' =>
    //                     'pending',

    //                 'trip_date' =>
    //                     $request->trip_date,

    //                 'direction' =>
    //                     $request->direction,
    //             ]

    //         ], 201);


    //     } catch (Throwable $e) {

    //         return response()->json([
    //             'status' => false,

    //             'message' =>
    //                 'Unable to submit ride request.',

    //             'error' =>
    //                 $e->getMessage(),

    //         ], 500);
    //     }
    // }

    public function requestRide(
    Request $request
    ) {
        try {

            $user =
                $request->user();


            /*
            |--------------------------------------------------------------------------
            | Validation
            |--------------------------------------------------------------------------
            */

            $request->validate([

                'trip_date' => [
                    'required',
                    'date',
                    'after_or_equal:today',
                ],

                'direction' => [
                    'required',
                    'in:home_to_work,work_to_home,both',
                ],

                'state_id' => [
                    'required',
                    'integer',
                    'exists:states,id',
                ],

                'city_id' => [
                    'required',
                    'integer',
                    'exists:cities,id',
                ],

                /*
                |--------------------------------------------------------------------------
                | NEW: Timezone
                |--------------------------------------------------------------------------
                */

                'timezone' => [
                    'required',
                    'timezone',
                ],

                /*
                * HOME -> WORK
                */
                'shift_start_time' => [
                    'nullable',
                    'required_if:direction,home_to_work,both',
                    'date_format:H:i',
                ],

                /*
                * WORK -> HOME
                */
                'shift_end_time' => [
                    'nullable',
                    'required_if:direction,work_to_home,both',
                    'date_format:H:i',
                ],

                'pickup_address' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'pickup_latitude' => [
                    'required',
                    'numeric',
                    'between:-90,90',
                ],

                'pickup_longitude' => [
                    'required',
                    'numeric',
                    'between:-180,180',
                ],

                'dropoff_address' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'dropoff_latitude' => [
                    'required',
                    'numeric',
                    'between:-90,90',
                ],

                'dropoff_longitude' => [
                    'required',
                    'numeric',
                    'between:-180,180',
                ],
            ]);


            /*
            |--------------------------------------------------------------------------
            | City Must Belong To Selected State
            |--------------------------------------------------------------------------
            */

            $cityExists =
                DB::table('cities')

                ->where(
                    'id',
                    $request->city_id
                )

                ->where(
                    'state_id',
                    $request->state_id
                )

                ->exists();


            if (!$cityExists) {

                return response()->json([
                    'status' => false,

                    'message' =>
                        'Selected city does not belong to selected state.',

                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Both Direction Time Validation
            |--------------------------------------------------------------------------
            */

            if (
                $request->direction === 'both'
                &&
                $request->shift_start_time
                &&
                $request->shift_end_time
            ) {

                $shiftStart =
                    Carbon::createFromFormat(
                        'H:i',
                        $request->shift_start_time
                    );


                $shiftEnd =
                    Carbon::createFromFormat(
                        'H:i',
                        $request->shift_end_time
                    );


                if (
                    $shiftEnd->lessThanOrEqualTo(
                        $shiftStart
                    )
                ) {

                    return response()->json([
                        'status' => false,

                        'message' =>
                            'Shift end time must be after shift start time.',

                    ], 422);
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Directions To Create
            |--------------------------------------------------------------------------
            |
            | both:
            |
            | Row 1 = home_to_work
            | Row 2 = work_to_home
            |
            */

            $directions =
                $request->direction === 'both'
                    ? [
                        'home_to_work',
                        'work_to_home',
                    ]
                    : [
                        $request->direction,
                    ];


            /*
            |--------------------------------------------------------------------------
            | Duplicate Check
            |--------------------------------------------------------------------------
            |
            | Duplicate only when:
            |
            | 1. Same Rider
            | 2. Same Date
            | 3. Same Direction
            | 4. Same Shift Time
            | 5. Booking is not cancelled
            |
            | HOME -> WORK:
            | Check shift_start_time
            |
            | WORK -> HOME:
            | Check shift_end_time
            |
            | Example:
            |
            | Existing:
            | 2026-12-05 | home_to_work | 08:00
            |
            | New:
            | 2026-12-05 | home_to_work | 08:00
            | -> Duplicate
            |
            | New:
            | 2026-12-05 | home_to_work | 10:00
            | -> Allowed
            |
            */

            foreach (
                $directions as $direction
            ) {

                /*
                |--------------------------------------------------------------------------
                | Get Requested Time
                |--------------------------------------------------------------------------
                */

                if (
                    $direction === 'home_to_work'
                ) {

                    $requestedTime =
                        $request->shift_start_time;

                    $timeColumn =
                        'shift_start_time';

                } else {

                    $requestedTime =
                        $request->shift_end_time;

                    $timeColumn =
                        'shift_end_time';
                }


                /*
                |--------------------------------------------------------------------------
                | Check Existing Request
                |--------------------------------------------------------------------------
                */

                $existing =
                    DB::table(
                        'trip_riders'
                    )

                    ->where(
                        'rider_id',
                        $user->id
                    )

                    ->where(
                        'requested_trip_date',
                        $request->trip_date
                    )

                    ->where(
                        'requested_direction',
                        $direction
                    )

                    ->whereTime(
                        $timeColumn,
                        '=',
                        $requestedTime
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

                    ->exists();


                /*
                |--------------------------------------------------------------------------
                | Duplicate Found
                |--------------------------------------------------------------------------
                */

                if ($existing) {

                    $directionName =
                        $direction === 'home_to_work'
                            ? 'Home to Work'
                            : 'Work to Home';


                    $formattedTime =
                        Carbon::createFromFormat(
                            'H:i',
                            $requestedTime
                        )
                        ->format(
                            'h:i A'
                        );


                    return response()->json([

                        'status' =>
                            false,

                        'message' =>
                            'You already have a '
                            . $directionName
                            . ' ride request for this date at '
                            . $formattedTime
                            . '.',

                    ], 422);
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Start Transaction
            |--------------------------------------------------------------------------
            */

            DB::beginTransaction();


            $createdRequests =
                [];


            /*
            |--------------------------------------------------------------------------
            | Create Required Request Rows
            |--------------------------------------------------------------------------
            */

            foreach (
                $directions as $direction
            ) {

                /*
                |--------------------------------------------------------------------------
                | HOME -> WORK
                |--------------------------------------------------------------------------
                */

                if (
                    $direction === 'home_to_work'
                ) {

                    $pickupAddress =
                        $request->pickup_address;

                    $pickupLatitude =
                        $request->pickup_latitude;

                    $pickupLongitude =
                        $request->pickup_longitude;


                    $dropoffAddress =
                        $request->dropoff_address;

                    $dropoffLatitude =
                        $request->dropoff_latitude;

                    $dropoffLongitude =
                        $request->dropoff_longitude;


                    $shiftStartTime =
                        $request->shift_start_time;

                    $shiftEndTime =
                        null;
                }


                /*
                |--------------------------------------------------------------------------
                | WORK -> HOME
                |--------------------------------------------------------------------------
                |
                | When "both" is selected:
                |
                | HOME -> WORK
                | pickup  = Home
                | dropoff = Work
                |
                | WORK -> HOME
                | pickup  = Work
                | dropoff = Home
                |
                */

                else {

                    if (
                        $request->direction === 'both'
                    ) {

                        /*
                        * Reverse route
                        */

                        $pickupAddress =
                            $request->dropoff_address;

                        $pickupLatitude =
                            $request->dropoff_latitude;

                        $pickupLongitude =
                            $request->dropoff_longitude;


                        $dropoffAddress =
                            $request->pickup_address;

                        $dropoffLatitude =
                            $request->pickup_latitude;

                        $dropoffLongitude =
                            $request->pickup_longitude;

                    } else {

                        /*
                        * Single work_to_home request.
                        *
                        * Request already contains actual
                        * work -> home pickup/dropoff.
                        */

                        $pickupAddress =
                            $request->pickup_address;

                        $pickupLatitude =
                            $request->pickup_latitude;

                        $pickupLongitude =
                            $request->pickup_longitude;


                        $dropoffAddress =
                            $request->dropoff_address;

                        $dropoffLatitude =
                            $request->dropoff_latitude;

                        $dropoffLongitude =
                            $request->dropoff_longitude;
                    }


                    $shiftStartTime =
                        null;

                    $shiftEndTime =
                        $request->shift_end_time;
                }


                /*
                |--------------------------------------------------------------------------
                | NEW: Get Relevant Local Time
                |--------------------------------------------------------------------------
                */

                $requestedTime =
                    $direction === 'home_to_work'
                        ? $shiftStartTime
                        : $shiftEndTime;


                /*
                |--------------------------------------------------------------------------
                | NEW: Convert Rider Local Date / Time To UTC
                |--------------------------------------------------------------------------
                |
                | Example:
                |
                | trip_date = 2026-12-18
                | time      = 10:00
                | timezone  = Asia/Kolkata
                |
                | UTC:
                | 2026-12-18 04:30:00
                |
                */

                $requestedTripUtc =
                    Carbon::createFromFormat(
                        'Y-m-d H:i',
                        $request->trip_date
                        . ' '
                        . $requestedTime,
                        $request->timezone
                    )
                    ->utc();


                /*
                |--------------------------------------------------------------------------
                | Insert Pending Rider Request
                |--------------------------------------------------------------------------
                */

                $tripRiderId =
                    DB::table(
                        'trip_riders'
                    )

                    ->insertGetId([

                        'trip_id' =>
                            null,

                        'rider_id' =>
                            $user->id,

                        'state_id' =>
                            $request->state_id,

                        'city_id' =>
                            $request->city_id,

                        'requested_trip_date' =>
                            $request->trip_date,


                        /*
                        |--------------------------------------------------------------------------
                        | NEW: Requested UTC Date Time
                        |--------------------------------------------------------------------------
                        */

                        'requested_trip_utc' =>
                            $requestedTripUtc
                                ->format(
                                    'Y-m-d H:i:s'
                                ),

                        /*
                        * Original mobile timezone.
                        */
                        'timezone' =>
                            $request->timezone,


                        'requested_direction' =>
                            $direction,

                        'shift_start_time' =>
                            $shiftStartTime,

                        'shift_end_time' =>
                            $shiftEndTime,


                        /*
                        * Pickup
                        */

                        'pickup_address' =>
                            $pickupAddress,

                        'pickup_latitude' =>
                            $pickupLatitude,

                        'pickup_longitude' =>
                            $pickupLongitude,


                        /*
                        * Dropoff
                        */

                        'dropoff_address' =>
                            $dropoffAddress,

                        'dropoff_latitude' =>
                            $dropoffLatitude,

                        'dropoff_longitude' =>
                            $dropoffLongitude,


                        /*
                        * Booking
                        */

                        'stop_order' =>
                            0,

                        'booking_status' =>
                            'confirmed',

                        'ride_status' =>
                            'waiting',

                        'fare_amount' =>
                            0,


                        /*
                        * Allocation
                        */

                        'allocation_status' =>
                            'pending',

                        'allocation_type' =>
                            'auto',

                        'allocated_at' =>
                            null,


                        /*
                        * Dates
                        */

                        'created_at' =>
                            now(),

                        'updated_at' =>
                            now(),
                    ]);


                /*
                |--------------------------------------------------------------------------
                | Response Data
                |--------------------------------------------------------------------------
                */

                $createdRequests[] = [

                    'trip_rider_id' =>
                        $tripRiderId,

                    'direction' =>
                        $direction,

                    'shift_start_time' =>
                        $shiftStartTime,

                    'shift_end_time' =>
                        $shiftEndTime,

                    'pickup_address' =>
                        $pickupAddress,

                    'dropoff_address' =>
                        $dropoffAddress,

                    'allocation_status' =>
                        'pending',
                ];
            }


            /*
            |--------------------------------------------------------------------------
            | Commit
            |--------------------------------------------------------------------------
            */

            DB::commit();


            /*
            |--------------------------------------------------------------------------
            | Ride Request Submitted Notification
            |--------------------------------------------------------------------------
            */

            if (!empty($user->fcm_token)) {

                $fcmnoti =
                    new FirebaseNotificationController();

                $fcmnoti->sendSingleNotification(
                    'Ride Request Submitted',
                    'Your ride request has been submitted successfully.',
                    '',
                    $user->device_type ?? 'android',
                    'ride_request',
                    '',
                    $user->fcm_token
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Response
            |--------------------------------------------------------------------------
            */

            return response()->json([

                'status' =>
                    true,

                'message' =>
                    $request->direction === 'both'
                        ? 'Home to Work and Work to Home ride requests submitted successfully.'
                        : 'Ride request submitted successfully.',

                'data' => [

                    'trip_date' =>
                        $request->trip_date,

                    'requested_direction' =>
                        $request->direction,

                    'requests' =>
                        $createdRequests,
                ]

            ], 201);


        } catch (
            \Illuminate\Validation\ValidationException $e
        ) {

            return response()->json([

                'status' =>
                    false,

                'message' =>
                    'Validation failed.',

                'errors' =>
                    $e->errors(),

            ], 422);


        } catch (Throwable $e) {

            if (
                DB::transactionLevel() > 0
            ) {

                DB::rollBack();
            }


            return response()->json([

                'status' =>
                    false,

                'message' =>
                    'Unable to submit ride request.',

                'error' =>
                    $e->getMessage(),

            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | update ride
    |--------------------------------------------------------------------------
    */

    public function editRideRequest(Request $request)
    {
        try {

            $user = $request->user();


            /*
            |--------------------------------------------------------------------------
            | Validation
            |--------------------------------------------------------------------------
            */

            $request->validate([

                'trip_rider_id' => [
                    'required',
                    'integer',
                    'exists:trip_riders,id',
                ],

                'trip_date' => [
                    'required',
                    'date',
                    'after_or_equal:today',
                ],

                'direction' => [
                    'required',
                    'in:home_to_work,work_to_home',
                ],

                'state_id' => [
                    'required',
                    'integer',
                    'exists:states,id',
                ],

                'city_id' => [
                    'required',
                    'integer',
                    'exists:cities,id',
                ],

                /*
                |--------------------------------------------------------------------------
                | NEW: Timezone
                |--------------------------------------------------------------------------
                */

                'timezone' => [
                    'required',
                    'timezone',
                ],

                'shift_start_time' => [
                    'nullable',
                    'required_if:direction,home_to_work',
                    'date_format:H:i',
                ],

                'shift_end_time' => [
                    'nullable',
                    'required_if:direction,work_to_home',
                    'date_format:H:i',
                ],

                'pickup_address' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'pickup_latitude' => [
                    'required',
                    'numeric',
                    'between:-90,90',
                ],

                'pickup_longitude' => [
                    'required',
                    'numeric',
                    'between:-180,180',
                ],

                'dropoff_address' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'dropoff_latitude' => [
                    'required',
                    'numeric',
                    'between:-90,90',
                ],

                'dropoff_longitude' => [
                    'required',
                    'numeric',
                    'between:-180,180',
                ],
            ]);


            /*
            |--------------------------------------------------------------------------
            | Rider Request
            |--------------------------------------------------------------------------
            */

            $tripRider =
                DB::table('trip_riders')

                ->where(
                    'id',
                    $request->trip_rider_id
                )

                ->where(
                    'rider_id',
                    $user->id
                )

                ->first();


            if (!$tripRider) {

                return response()->json([
                    'status' => false,
                    'message' => 'Ride request not found.',
                ], 404);
            }


            /*
            |--------------------------------------------------------------------------
            | Cancelled / Completed Cannot Be Edited
            |--------------------------------------------------------------------------
            */

            if (
                in_array(
                    $tripRider->booking_status,
                    [
                        'cancelled',
                        'completed',
                    ]
                )
            ) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Cancelled or completed ride cannot be edited.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Already Allocated
            |--------------------------------------------------------------------------
            |
            | Once driver is allocated we do not allow editing because changing
            | pickup/dropoff/time may invalidate the current allocation.
            |
            */

            if (
                $tripRider->allocation_status !== 'pending'
                ||
                $tripRider->trip_id !== null
            ) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Ride request cannot be edited after driver allocation.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | City Must Belong To State
            |--------------------------------------------------------------------------
            */

            $cityExists =
                DB::table('cities')

                ->where(
                    'id',
                    $request->city_id
                )

                ->where(
                    'state_id',
                    $request->state_id
                )

                ->exists();


            if (!$cityExists) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Selected city does not belong to selected state.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Relevant Shift Time
            |--------------------------------------------------------------------------
            */

            if (
                $request->direction === 'home_to_work'
            ) {

                $shiftStartTime =
                    $request->shift_start_time;

                $shiftEndTime =
                    null;

                $requestedTime =
                    $request->shift_start_time;

                $timeColumn =
                    'shift_start_time';

            } else {

                $shiftStartTime =
                    null;

                $shiftEndTime =
                    $request->shift_end_time;

                $requestedTime =
                    $request->shift_end_time;

                $timeColumn =
                    'shift_end_time';
            }


            /*
            |--------------------------------------------------------------------------
            | NEW: Convert Rider Local Date / Time To UTC
            |--------------------------------------------------------------------------
            */

            $requestedTripUtc =
                Carbon::createFromFormat(
                    'Y-m-d H:i',
                    $request->trip_date
                    . ' '
                    . $requestedTime,
                    $request->timezone
                )
                ->utc();


            /*
            |--------------------------------------------------------------------------
            | Check Duplicate
            |--------------------------------------------------------------------------
            |
            | Same rider + same date + same direction + same time.
            |
            | Exclude current trip_rider_id.
            |
            */

            $duplicate =
                DB::table('trip_riders')

                ->where(
                    'rider_id',
                    $user->id
                )

                ->where(
                    'id',
                    '!=',
                    $tripRider->id
                )

                ->where(
                    'requested_trip_date',
                    $request->trip_date
                )

                ->where(
                    'requested_direction',
                    $request->direction
                )

                ->whereTime(
                    $timeColumn,
                    '=',
                    $requestedTime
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

                ->exists();


            if ($duplicate) {

                $directionName =
                    $request->direction === 'home_to_work'
                        ? 'Home to Work'
                        : 'Work to Home';


                $formattedTime =
                    Carbon::createFromFormat(
                        'H:i',
                        $requestedTime
                    )
                    ->format('h:i A');


                return response()->json([
                    'status' => false,

                    'message' =>
                        'You already have a '
                        . $directionName
                        . ' ride request for this date at '
                        . $formattedTime
                        . '.',

                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Update
            |--------------------------------------------------------------------------
            */

            DB::table('trip_riders')

                ->where(
                    'id',
                    $tripRider->id
                )

                ->update([

                    'state_id' =>
                        $request->state_id,

                    'city_id' =>
                        $request->city_id,

                    'requested_trip_date' =>
                        $request->trip_date,


                    /*
                    |--------------------------------------------------------------------------
                    | NEW: UTC Requested Trip Date Time
                    |--------------------------------------------------------------------------
                    */

                    'requested_trip_utc' =>
                        $requestedTripUtc
                            ->format(
                                'Y-m-d H:i:s'
                            ),

                    /*
                    |--------------------------------------------------------------------------
                    | NEW: Original User Timezone
                    |--------------------------------------------------------------------------
                    */

                    'timezone' =>
                        $request->timezone,


                    'requested_direction' =>
                        $request->direction,

                    'shift_start_time' =>
                        $shiftStartTime,

                    'shift_end_time' =>
                        $shiftEndTime,

                    'pickup_address' =>
                        $request->pickup_address,

                    'pickup_latitude' =>
                        $request->pickup_latitude,

                    'pickup_longitude' =>
                        $request->pickup_longitude,

                    'dropoff_address' =>
                        $request->dropoff_address,

                    'dropoff_latitude' =>
                        $request->dropoff_latitude,

                    'dropoff_longitude' =>
                        $request->dropoff_longitude,

                    /*
                    * Reset calculated values because
                    * pickup/dropoff may have changed.
                    */

                    'distance_miles' =>
                        null,

                    'pickup_distance_from_route' =>
                        null,

                    'fare_amount' =>
                        0,

                    'allocation_status' =>
                        'pending',

                    'allocated_at' =>
                        null,

                    'updated_at' =>
                        now(),
                ]);


            return response()->json([
                'status' => true,

                'message' =>
                    'Ride request updated successfully.',

                'data' => [
                    'trip_rider_id' =>
                        $tripRider->id,

                    'trip_date' =>
                        $request->trip_date,

                    'direction' =>
                        $request->direction,

                    'shift_start_time' =>
                        $shiftStartTime,

                    'shift_end_time' =>
                        $shiftEndTime,

                    'allocation_status' =>
                        'pending',

                    'booking_status' =>
                        'confirmed',
                ],

            ], 200);


        } catch (
            \Illuminate\Validation\ValidationException $e
        ) {

            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);


        } catch (Throwable $e) {

            return response()->json([
                'status' => false,
                'message' => 'Unable to update ride request.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }
    
    /*
        |--------------------------------------------------------------------------
        | Only Pending Request Can Be Cancelled
        |--------------------------------------------------------------------------
        |
        | Allowed:
        |
        | booking_status    = confirmed
        | allocation_status = pending
        | trip_id           = NULL
        |
        | Not Allowed:
        |
        | allocated
        | finalized
        | completed
        |
    */
    
    public function cancelRideRequest(Request $request)
    {
        try {

            $user =
                $request->user();


            /*
            |--------------------------------------------------------------------------
            | Validation
            |--------------------------------------------------------------------------
            */

            $request->validate([

                'trip_rider_id' => [
                    'required',
                    'integer',
                    'exists:trip_riders,id',
                ],
            ]);


            DB::beginTransaction();


            /*
            |--------------------------------------------------------------------------
            | Lock Rider Request
            |--------------------------------------------------------------------------
            */

            $tripRider =
                DB::table('trip_riders')

                ->where(
                    'id',
                    $request->trip_rider_id
                )

                ->where(
                    'rider_id',
                    $user->id
                )

                ->lockForUpdate()

                ->first();


            if (!$tripRider) {

                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'message' => 'Ride request not found.',
                ], 404);
            }


            /*
            |--------------------------------------------------------------------------
            | Already Cancelled
            |--------------------------------------------------------------------------
            */

            if (
                $tripRider->booking_status
                === 'cancelled'
            ) {

                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Ride request is already cancelled.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Completed Ride
            |--------------------------------------------------------------------------
            */

            if (
                $tripRider->booking_status
                === 'completed'
            ) {

                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Completed ride cannot be cancelled.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Only Pending Request Can Be Cancelled
            |--------------------------------------------------------------------------
            |
            | Allowed:
            |
            | booking_status    = confirmed
            | allocation_status = pending
            | trip_id           = NULL
            |
            | Not Allowed:
            |
            | allocated
            | finalized
            | completed
            |
            */

            if (
                $tripRider->booking_status
                !== 'confirmed'
                ||
                $tripRider->allocation_status
                !== 'pending'
                ||
                $tripRider->trip_id !== null
            ) {

                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Ride request cannot be cancelled after driver allocation.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Cancel Pending Request
            |--------------------------------------------------------------------------
            */

            DB::table('trip_riders')

                ->where(
                    'id',
                    $tripRider->id
                )

                ->update([

                    'booking_status' =>
                        'cancelled',

                    'allocation_status' =>
                        'cancelled',

                    'updated_at' =>
                        now(),
                ]);


            DB::commit();

            /*
            |--------------------------------------------------------------------------
            | Ride Request Cancelled Notification
            |--------------------------------------------------------------------------
            */

            if (!empty($user->fcm_token)) {

                try {

                    $firebase =
                        new FirebaseNotificationController();

                    $firebase->sendSingleNotification(
                        'Ride Request Cancelled',
                        'Your ride request has been cancelled successfully.',
                        '',
                        $user->device_type ?? 'android',
                        'ride_request',
                        (string) $tripRider->id,
                        $user->fcm_token
                    );

                } catch (\Throwable $e) {

                    \Log::error(
                        'Ride request cancellation notification failed.',
                        [
                            'trip_rider_id' =>
                                $tripRider->id,

                            'rider_id' =>
                                $user->id,

                            'message' =>
                                $e->getMessage(),
                        ]
                    );
                }
            }


            return response()->json([

                'status' =>
                    true,

                'message' =>
                    'Ride request cancelled successfully.',

                'data' => [

                    'trip_rider_id' =>
                        $tripRider->id,

                    'booking_status' =>
                        'cancelled',

                    'allocation_status' =>
                        'cancelled',
                ],

            ], 200);


        } catch (
            \Illuminate\Validation\ValidationException $e
        ) {

            if (
                DB::transactionLevel() > 0
            ) {
                DB::rollBack();
            }


            return response()->json([
                'status' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);


        } catch (Throwable $e) {

            if (
                DB::transactionLevel() > 0
            ) {
                DB::rollBack();
            }


            return response()->json([
                'status' => false,
                'message' => 'Unable to cancel ride request.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | My Ride Requests / Trips
    |--------------------------------------------------------------------------
    */

    public function myTrips(
        Request $request
    ) {
        $user =
            $request->user();


        /*
        |--------------------------------------------------------------------------
        | Base Query
        |--------------------------------------------------------------------------
        */

        $baseQuery =
            DB::table(
                'trip_riders as tr'
            )

            ->leftJoin(
                'trips as t',
                't.id',
                '=',
                'tr.trip_id'
            )

            ->leftJoin(
                'users as driver',
                'driver.id',
                '=',
                't.driver_id'
            )

            ->leftJoin(
                'driver_profiles as dp',
                'dp.user_id',
                '=',
                'driver.id'
            )

            ->where(
                'tr.rider_id',
                $user->id
            )

            ->select(

                'tr.id as trip_rider_id',

                'tr.requested_trip_date',

                'tr.requested_direction',

                'tr.shift_start_time',

                'tr.shift_end_time',

                'tr.allocation_status',

                'tr.booking_status',

                'tr.ride_status',

                'tr.pickup_address',

               // 'tr.pickup_latitude',

               // 'tr.pickup_longitude',

                'tr.dropoff_address',

               // 'tr.dropoff_latitude',

               // 'tr.dropoff_longitude',

                'tr.distance_miles',

                'tr.pickup_distance_from_route',

                'tr.fare_amount',

                'tr.allocated_at',

                't.id as trip_id',

                't.trip_date',

                't.direction',

                't.departure_time',

                't.status as trip_status',

                'driver.id as driver_id',

                'driver.full_name as driver_name',

                'dp.profile_photo as driver_photo',

                DB::raw("
                    CASE
                        WHEN t.driver_id IS NOT NULL
                        AND EXISTS (
                            SELECT 1
                            FROM rider_blocked_drivers rbd
                            WHERE rbd.rider_id = tr.rider_id
                            AND rbd.driver_id = t.driver_id
                        )
                        THEN 1
                        ELSE 0
                    END AS driver_blocked
                "),

                'tr.created_at'
            );


        /*
        |--------------------------------------------------------------------------
        | Upcoming
        |--------------------------------------------------------------------------
        |
        | Active ride requests / rides.
        |
        | Conditions:
        |
        | 1. booking_status = confirmed
        |
        | 2. allocation_status must be:
        |       pending
        |       allocated
        |       finalized
        |
        | 3. Ride date/time must be upcoming:
        |
        |    requested_trip_date > today
        |
        |    OR
        |
        |    requested_trip_date = today
        |    AND
        |
        |    HOME -> WORK
        |    shift_start_time >= current time
        |
        |    WORK -> HOME
        |    shift_end_time >= current time
        |
        |
        | Example:
        |
        | Current Date: 2026-12-03
        | Current Time: 15:00
        |
        | 2026-12-03 | home_to_work | 08:00
        | -> NOT upcoming
        |
        | 2026-12-03 | home_to_work | 17:00
        | -> Upcoming
        |
        | 2026-12-03 | work_to_home | 14:00
        | -> NOT upcoming
        |
        | 2026-12-03 | work_to_home | 18:00
        | -> Upcoming
        |
        | 2026-12-04 | home_to_work | 08:00
        | -> Upcoming
        |
        */

        $now =
            now(
                config('app.timezone')
            );

        $today =
            $now->toDateString();

        $currentTime =
            $now->format('H:i:s');


        $upcoming =
            (clone $baseQuery)

            ->where(
                'tr.booking_status',
                'confirmed'
            )

            ->whereIn(
                'tr.allocation_status',
                [
                    'pending',
                    'allocated',
                    'finalized',
                ]
            )

            ->where(function ($query) use (
                $today,
                $currentTime
            ) {

                /*
                * Future dates
                */
                $query
                    ->whereDate(
                        'tr.requested_trip_date',
                        '>',
                        $today
                    )

                    /*
                    * OR today's future trips
                    */
                    ->orWhere(function ($todayQuery) use (
                        $today,
                        $currentTime
                    ) {

                        $todayQuery
                            ->whereDate(
                                'tr.requested_trip_date',
                                $today
                            )

                            ->where(function ($timeQuery) use (
                                $currentTime
                            ) {

                                /*
                                * Home -> Work
                                */
                                $timeQuery
                                    ->where(function ($q) use (
                                        $currentTime
                                    ) {

                                        $q
                                            ->where(
                                                'tr.requested_direction',
                                                'home_to_work'
                                            )

                                            ->whereTime(
                                                'tr.shift_start_time',
                                                '>=',
                                                $currentTime
                                            );
                                    })

                                    /*
                                    * Work -> Home
                                    */
                                    ->orWhere(function ($q) use (
                                        $currentTime
                                    ) {

                                        $q
                                            ->where(
                                                'tr.requested_direction',
                                                'work_to_home'
                                            )

                                            ->whereTime(
                                                'tr.shift_end_time',
                                                '>=',
                                                $currentTime
                                            );
                                    });
                            });
                    });
            })

            ->orderBy(
                'tr.requested_trip_date',
                'asc'
            )

            ->orderBy(
                'tr.created_at',
                'desc'
            )

            ->get();


        /*
        |--------------------------------------------------------------------------
        | Completed
        |--------------------------------------------------------------------------
        */

        $completed =
            (clone $baseQuery)

            ->where(
                'tr.booking_status',
                'completed'
            )

            ->orderByDesc(
                'tr.requested_trip_date'
            )

            ->orderByDesc(
                'tr.created_at'
            )

            ->get();


        /*
        |--------------------------------------------------------------------------
        | Cancelled
        |--------------------------------------------------------------------------
        */

        $cancelled =
            (clone $baseQuery)

            ->where(
                'tr.booking_status',
                'cancelled'
            )

            ->orderByDesc(
                'tr.requested_trip_date'
            )

            ->orderByDesc(
                'tr.created_at'
            )

            ->get();


        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return response()->json([
            'status' => true,

            'message' =>
                'Rider trips fetched successfully.',

            'data' => [

                'upcoming' => [
                    'count' =>
                        $upcoming->count(),

                    'trips' =>
                        $upcoming,
                ],

                'completed' => [
                    'count' =>
                        $completed->count(),

                    'trips' =>
                        $completed,
                ],

                'cancelled' => [
                    'count' =>
                        $cancelled->count(),

                    'trips' =>
                        $cancelled,
                ],
            ],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Allocated Trip Detail
    |--------------------------------------------------------------------------
    */

    public function tripDetail(Request $request)
    {
        $request->validate([
            'trip_id' => [
                'required',
                'integer',
                'exists:trips,id',
            ],
        ]);


        $user =
            $request->user();


        $tripId =
            (int) $request->trip_id;


        /*
        |--------------------------------------------------------------------------
        | Allocated Trip Detail
        |--------------------------------------------------------------------------
        */

        $trip =
            DB::table(
                'trip_riders as tr'
            )

            ->join(
                'trips as t',
                't.id',
                '=',
                'tr.trip_id'
            )

            ->join(
                'users as driver',
                'driver.id',
                '=',
                't.driver_id'
            )

            ->leftJoin(
                'driver_profiles as dp',
                'dp.user_id',
                '=',
                'driver.id'
            )

            ->leftJoin(
                'driver_vehicles as dv',
                'dv.user_id',
                '=',
                'driver.id'
            )

            ->where(
                't.id',
                $tripId
            )

            ->where(
                'tr.rider_id',
                $user->id
            )

            ->select(

                't.*',

                'tr.id as trip_rider_id',

                'tr.booking_status',

                'tr.ride_status',

                'tr.allocation_status',

                'tr.fare_amount',

                'tr.distance_miles',

                'tr.pickup_distance_from_route',

                'tr.pickup_address',

                'tr.pickup_latitude',

                'tr.pickup_longitude',

                'tr.dropoff_address',

                'tr.dropoff_latitude',

                'tr.dropoff_longitude',

                'tr.estimated_pickup_time',

                'tr.stop_order',

                'driver.full_name as driver_name',

                'driver.country_code as driver_country_code',

                'driver.phone_number as driver_phone_number',

                'dp.profile_photo as driver_photo',

                'dv.car_make',

                'dv.car_model',

                'dv.car_color',

                'dv.license_plate_number'
            )

            ->first();


        if (!$trip) {

            return response()->json([
                'status' => false,
                'message' =>
                    'Trip not found.',
            ], 404);
        }


        /*
        |--------------------------------------------------------------------------
        | Driver Photo URL
        |--------------------------------------------------------------------------
        */

        if (!empty($trip->driver_photo)) {

            $trip->driver_photo_url =
                asset(
                    'storage/' .
                    $trip->driver_photo
                );

        } else {

            $trip->driver_photo_url =
                null;
        }


        /*
        |--------------------------------------------------------------------------
        | Rider Stops
        |--------------------------------------------------------------------------
        */

        $stops =
            DB::table(
                'trip_riders as tr'
            )

            ->join(
                'users as rider',
                'rider.id',
                '=',
                'tr.rider_id'
            )

            ->where(
                'tr.trip_id',
                $tripId
            )

            ->where(
                'tr.booking_status',
                'confirmed'
            )

            ->whereIn(
                'tr.allocation_status',
                [
                    'allocated',
                    'finalized',
                ]
            )

            ->orderBy(
                'tr.stop_order'
            )

            ->select(

                'tr.id as trip_rider_id',

                'tr.rider_id',

                'tr.stop_order',

                'tr.pickup_address',

                'tr.pickup_latitude',

                'tr.pickup_longitude',

                'tr.dropoff_address',

                'tr.dropoff_latitude',

                'tr.dropoff_longitude',

                'tr.estimated_pickup_time',

                'tr.ride_status',

                'rider.full_name as rider_name'
            )

            ->get();


        /*
        |--------------------------------------------------------------------------
        | Driver Payment Methods
        |--------------------------------------------------------------------------
        */

        $paymentMethods =
            DB::table(
                'driver_payment_methods as dpm'
            )

            ->join(
                'payment_methods as pm',
                'pm.id',
                '=',
                'dpm.payment_method_id'
            )

            ->where(
                'dpm.user_id',
                $trip->driver_id
            )

            ->where(
                'pm.is_active',
                1
            )

            ->select(

                'pm.id',

                'pm.name',

                'pm.slug',

                'pm.icon'
            )

            ->get();


        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return response()->json([

            'status' =>
                true,

            'message' =>
                'Trip details fetched successfully.',

            'data' => [

                'trip' =>
                    $trip,

                'stops' =>
                    $stops,

                'payment_methods' =>
                    $paymentMethods,
            ]

        ], 200);
    }


    /*
    |--------------------------------------------------------------------------
    | Cancel Rider Request / Allocation
    |--------------------------------------------------------------------------
    */

    // public function cancelRequest(
    //     Request $request,
    //     int $tripRiderId
    // ) {

    //     $user =
    //         $request->user();


    //     $request->validate([

    //         'reason' => [
    //             'nullable',
    //             'string',
    //             'max:500',
    //         ],
    //     ]);


    //     $booking =
    //         DB::table(
    //             'trip_riders'
    //         )

    //         ->where(
    //             'id',
    //             $tripRiderId
    //         )

    //         ->where(
    //             'rider_id',
    //             $user->id
    //         )

    //         ->where(
    //             'booking_status',
    //             '!=',
    //             'cancelled'
    //         )

    //         ->first();


    //     if (!$booking) {

    //         return response()->json([
    //             'status' => false,
    //             'message' =>
    //                 'Ride request not found.',
    //         ], 404);
    //     }


    //     DB::table(
    //         'trip_riders'
    //     )

    //     ->where(
    //         'id',
    //         $tripRiderId
    //     )

    //     ->update([

    //         'booking_status' =>
    //             'cancelled',

    //         'allocation_status' =>
    //             'cancelled',

    //         'cancelled_at' =>
    //             now(),

    //         'cancelled_by' =>
    //             'rider',

    //         'cancel_reason' =>
    //             $request->reason,

    //         'updated_at' =>
    //             now(),
    //     ]);


    //     return response()->json([
    //         'status' => true,

    //         'message' =>
    //             'Ride request cancelled successfully.',
    //     ]);
    // }


    /*
    |--------------------------------------------------------------------------
    | Get Rider Profile
    |--------------------------------------------------------------------------
    */
    public function showProfile(Request $request)
    {
        try {

            $user = $request->user();

            if (
                !$user ||
                $user->role !== 'rider'
            ) {

                return response()->json([
                    'status' => false,
                    'message' => 'Rider access only.',
                ], 403);
            }


            $profile =
                DB::table('users as u')

                    ->leftJoin(
                        'rider_profiles as rp',
                        'rp.user_id',
                        '=',
                        'u.id'
                    )

                    ->where(
                        'u.id',
                        $user->id
                    )

                    ->select(
                        'u.id',
                        'u.full_name',
                        'u.email',
                        'u.country_code',
                        'u.phone_number',
                        'u.role',

                        'rp.address',
                        'rp.profile_photo',
                        'rp.verification_status',
                        'rp.rejection_reason'
                    )

                    ->first();


            if (!$profile) {

                return response()->json([
                    'status' => false,
                    'message' => 'Rider profile not found.',
                ], 404);
            }


            return response()->json([
                'status' => true,
                'data' => $profile,
            ]);


        } catch (\Throwable $e) {

            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to load rider profile.',
                'error' =>
                    $e->getMessage(),
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Update Rider Profile
    |--------------------------------------------------------------------------
    */

    public function updateProfile(Request $request)
    {
        try {

            $user = $request->user();


            if (
                !$user ||
                $user->role !== 'rider'
            ) {

                return response()->json([
                    'status' => false,
                    'message' => 'Rider access only.',
                ], 403);
            }


            /*
            |--------------------------------------------------------------------------
            | Validation
            |--------------------------------------------------------------------------
            */

            $request->validate([

                'full_name' => [
                    'nullable',
                    'string',
                    'max:255',
                ],

                'email' => [
                    'nullable',
                    'email',
                    'max:255',
                ],

                'country_code' => [
                    'nullable',
                    'string',
                    'max:10',
                ],

                'phone_number' => [
                    'nullable',
                    'string',
                    'max:30',
                ],

                'address' => [
                    'nullable',
                    'string',
                    'max:500',
                ],

                'profile_photo' => [
                    'nullable',
                    'image',
                    'mimes:jpg,jpeg,png,webp',
                    'max:5120',
                ],
            ]);


            /*
            |--------------------------------------------------------------------------
            | Duplicate Email Check
            |--------------------------------------------------------------------------
            */

            if (
                $request->filled(
                    'email'
                )
            ) {

                $emailExists =
                    DB::table('users')

                        ->where(
                            'email',
                            $request->email
                        )

                        ->where(
                            'id',
                            '!=',
                            $user->id
                        )

                        ->exists();


                if ($emailExists) {

                    return response()->json([
                        'status' => false,
                        'message' =>
                            'This email address is already registered.',
                    ], 422);
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Duplicate Phone Check
            |--------------------------------------------------------------------------
            */

            $countryCode =
                $request->has(
                    'country_code'
                )
                    ? $request->country_code
                    : $user->country_code;


            $phoneNumber =
                $request->has(
                    'phone_number'
                )
                    ? $request->phone_number
                    : $user->phone_number;


            if (
                $countryCode &&
                $phoneNumber
            ) {

                $phoneExists =
                    DB::table('users')

                        ->where(
                            'country_code',
                            $countryCode
                        )

                        ->where(
                            'phone_number',
                            $phoneNumber
                        )

                        ->where(
                            'id',
                            '!=',
                            $user->id
                        )

                        ->exists();


                if ($phoneExists) {

                    return response()->json([
                        'status' => false,
                        'message' =>
                            'This phone number is already registered with another account.',
                    ], 422);
                }
            }


            DB::beginTransaction();


            /*
            |--------------------------------------------------------------------------
            | Update Users Table
            |--------------------------------------------------------------------------
            */

            $userData = [];


            if (
                $request->has(
                    'full_name'
                )
            ) {

                $userData[
                    'full_name'
                ] =
                    $request->full_name;
            }


            if (
                $request->has(
                    'email'
                )
            ) {

                $userData[
                    'email'
                ] =
                    $request->email;
            }


            if (
                $request->has(
                    'country_code'
                )
            ) {

                $userData[
                    'country_code'
                ] =
                    $request->country_code;
            }


            if (
                $request->has(
                    'phone_number'
                )
            ) {

                $userData[
                    'phone_number'
                ] =
                    $request->phone_number;
            }


            if (
                !empty(
                    $userData
                )
            ) {

                $userData[
                    'updated_at'
                ] =
                    now();


                DB::table('users')

                    ->where(
                        'id',
                        $user->id
                    )

                    ->update(
                        $userData
                    );
            }


            /*
            |--------------------------------------------------------------------------
            | Rider Profile
            |--------------------------------------------------------------------------
            */

            $riderProfile =
                DB::table(
                    'rider_profiles'
                )

                ->where(
                    'user_id',
                    $user->id
                )

                ->first();


            $profileData = [];


            /*
            |--------------------------------------------------------------------------
            | Address
            |--------------------------------------------------------------------------
            */

            if (
                $request->has(
                    'address'
                )
            ) {

                $profileData[
                    'address'
                ] =
                    trim(
                        $request->address
                    );
            }


            /*
            |--------------------------------------------------------------------------
            | Profile Photo
            |--------------------------------------------------------------------------
            */

            if (
                $request->hasFile(
                    'profile_photo'
                )
            ) {

                /*
                * Delete old image
                */

                if (
                    $riderProfile &&
                    !empty(
                        $riderProfile
                            ->profile_photo
                    )
                ) {

                    Storage::disk(
                        'public'
                    )
                    ->delete(
                        $riderProfile
                            ->profile_photo
                    );
                }


                $profilePhoto =
                    $request
                        ->file(
                            'profile_photo'
                        )

                        ->store(
                            'riders/profile',
                            'public'
                        );


                $profileData[
                    'profile_photo'
                ] =
                    $profilePhoto;
            }


            /*
            |--------------------------------------------------------------------------
            | Update / Insert Rider Profile
            |--------------------------------------------------------------------------
            */

            if (
                !empty(
                    $profileData
                )
            ) {

                $profileData[
                    'updated_at'
                ] =
                    now();


                if ($riderProfile) {

                    DB::table(
                        'rider_profiles'
                    )

                    ->where(
                        'user_id',
                        $user->id
                    )

                    ->update(
                        $profileData
                    );

                } else {

                    $profileData[
                        'user_id'
                    ] =
                        $user->id;


                    $profileData[
                        'verification_status'
                    ] =
                        'pending';


                    $profileData[
                        'rejection_reason'
                    ] =
                        null;


                    $profileData[
                        'created_at'
                    ] =
                        now();


                    DB::table(
                        'rider_profiles'
                    )

                    ->insert(
                        $profileData
                    );
                }
            }


            DB::commit();


            /*
            |--------------------------------------------------------------------------
            | Updated Profile Response
            |--------------------------------------------------------------------------
            */

            $profile =
                DB::table('users as u')

                    ->leftJoin(
                        'rider_profiles as rp',
                        'rp.user_id',
                        '=',
                        'u.id'
                    )

                    ->where(
                        'u.id',
                        $user->id
                    )

                    ->select(
                        'u.id',
                        'u.role',
                        'u.full_name',
                        'u.email',
                        'u.country_code',
                        'u.phone_number',

                        'rp.address',
                        'rp.profile_photo',
                        'rp.verification_status',
                        'rp.rejection_reason'
                    )

                    ->first();


            $profile->profile_photo_url =
                !empty(
                    $profile->profile_photo
                )
                    ? asset(
                        'storage/'
                        . $profile->profile_photo
                    )
                    : null;


            return response()->json([
                'status' => true,
                'message' =>
                    'Rider profile updated successfully.',
                'data' =>
                    $profile,
            ]);


        } catch (
            \Illuminate\Validation\ValidationException $e
        ) {

            if (
                DB::transactionLevel()
                > 0
            ) {

                DB::rollBack();
            }


            throw $e;


        } catch (\Throwable $e) {

            if (
                DB::transactionLevel()
                > 0
            ) {

                DB::rollBack();
            }


            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to update rider profile.',
                'error' =>
                    $e->getMessage(),
            ], 500);
        }
    }


    // Block Driver
    public function blockDriver(Request $request)
    {
        try {

            $user =
                $request->user();


            if (
                !$user
                ||
                $user->role !== 'rider'
            ) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Rider access only.',
                ], 403);
            }


            $request->validate([

                'driver_id' => [
                    'required',
                    'integer',
                    'exists:users,id',
                ],

                'reason' => [
                    'nullable',
                    'string',
                    'max:500',
                ],
            ]);


            /*
            |--------------------------------------------------------------------------
            | Driver Validation
            |--------------------------------------------------------------------------
            */

            $driver =
                DB::table('users')

                    ->where(
                        'id',
                        $request->driver_id
                    )

                    ->where(
                        'role',
                        'driver'
                    )

                    ->first();


            if (!$driver) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Driver not found.',
                ], 404);
            }


            /*
            |--------------------------------------------------------------------------
            | Cannot Block Yourself
            |--------------------------------------------------------------------------
            */

            if (
                (int) $user->id
                ===
                (int) $driver->id
            ) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'You cannot block yourself.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Already Blocked
            |--------------------------------------------------------------------------
            */

            $alreadyBlocked =
                DB::table(
                    'rider_blocked_drivers'
                )

                ->where(
                    'rider_id',
                    $user->id
                )

                ->where(
                    'driver_id',
                    $driver->id
                )

                ->exists();


            if ($alreadyBlocked) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Driver is already blocked.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Block Driver
            |--------------------------------------------------------------------------
            */

            DB::table(
                'rider_blocked_drivers'
            )

            ->insert([

                'rider_id' =>
                    $user->id,

                'driver_id' =>
                    $driver->id,

                'reason' =>
                    $request->reason,

                'created_at' =>
                    now(),

                'updated_at' =>
                    now(),
            ]);


            return response()->json([
                'status' => true,
                'message' =>
                    'Driver blocked successfully.',
            ], 200);


        } catch (
            \Illuminate\Validation\ValidationException $e
        ) {

            return response()->json([
                'status' => false,
                'message' =>
                    'Validation failed.',
                'errors' =>
                    $e->errors(),
            ], 422);


        } catch (\Throwable $e) {

            \Log::error(
                'Block Driver Error',
                [
                    'rider_id' =>
                        $request->user()->id
                        ?? null,

                    'driver_id' =>
                        $request->driver_id
                        ?? null,

                    'message' =>
                        $e->getMessage(),
                ]
            );


            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to block driver.',
            ], 500);
        }
    }

    // Unblock Driver
    public function unblockDriver(Request $request)
    {
        try {

            $user =
                $request->user();


            if (
                !$user
                ||
                $user->role !== 'rider'
            ) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Rider access only.',
                ], 403);
            }


            $request->validate([

                'driver_id' => [
                    'required',
                    'integer',
                    'exists:users,id',
                ],
            ]);


            $blocked =
                DB::table(
                    'rider_blocked_drivers'
                )

                ->where(
                    'rider_id',
                    $user->id
                )

                ->where(
                    'driver_id',
                    $request->driver_id
                )

                ->first();


            if (!$blocked) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Driver is not blocked.',
                ], 404);
            }


            DB::table(
                'rider_blocked_drivers'
            )

            ->where(
                'id',
                $blocked->id
            )

            ->delete();


            return response()->json([
                'status' => true,
                'message' =>
                    'Driver unblocked successfully.',
            ], 200);


        } catch (
            \Illuminate\Validation\ValidationException $e
        ) {

            return response()->json([
                'status' => false,
                'message' =>
                    'Validation failed.',
                'errors' =>
                    $e->errors(),
            ], 422);


        } catch (\Throwable $e) {

            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to unblock driver.',
                'error' =>
                    $e->getMessage(),
            ], 500);
        }
    }
}