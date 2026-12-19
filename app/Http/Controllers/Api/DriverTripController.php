<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DriverRouteService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Throwable;
use App\Http\Controllers\FirebaseNotificationController;
use Illuminate\Support\Facades\Log;

class DriverTripController extends Controller
{
    /*
     * 
     * direction = home_to_work
        → shift_start_time required
        → shift_end_time NOT required
        → only home_to_work route calculate
        → only home_to_work trip create

        direction = work_to_home
        → shift_end_time required
        → shift_start_time NOT required
        → only work_to_home route calculate
        → only work_to_home trip create

        direction = both
        → shift_start_time required
        → shift_end_time required
        → both routes calculate
        → both trips create
    */

    public function saveCommutePlan(
    Request $request,
    DriverRouteService $routeService
    ) {
        try {

            $user = $request->user();


            /*
            |--------------------------------------------------------------------------
            | Driver Check
            |--------------------------------------------------------------------------
            */

            if (
                !$user ||
                $user->role !== 'driver'
            ) {

                return response()->json([
                    'status' => false,
                    'message' => 'Driver access only.',
                ], 403);
            }


            /*
            |--------------------------------------------------------------------------
            | Validation
            |--------------------------------------------------------------------------
            */

            $request->validate([

                /*
                * Direction
                */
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
                * NEW:
                * Mobile device timezone.
                *
                * Example:
                * Asia/Kolkata
                * America/New_York
                * Europe/London
                */
                'timezone' => [
                    'required',
                    'timezone',
                ],


                /*
                * Home
                */
                'home_address' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'home_latitude' => [
                    'required',
                    'numeric',
                    'between:-90,90',
                ],

                'home_longitude' => [
                    'required',
                    'numeric',
                    'between:-180,180',
                ],


                /*
                * Workplace
                */
                'workplace_name' => [
                    'nullable',
                    'string',
                    'max:150',
                ],

                'workplace_address' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'workplace_latitude' => [
                    'required',
                    'numeric',
                    'between:-90,90',
                ],

                'workplace_longitude' => [
                    'required',
                    'numeric',
                    'between:-180,180',
                ],


                /*
                * Date
                */
                'commute_date' => [
                    'required',
                    'date',
                    'after_or_equal:today',
                ],


                /*
                * HOME -> WORK
                *
                * Required only when:
                * home_to_work
                * both
                */
                'shift_start_time' => [
                    'nullable',
                    'required_if:direction,home_to_work,both',
                    'date_format:H:i',
                ],


                /*
                * WORK -> HOME
                *
                * Required only when:
                * work_to_home
                * both
                */
                'shift_end_time' => [
                    'nullable',
                    'required_if:direction,work_to_home,both',
                    'date_format:H:i',
                ],


                /*
                * Seats
                */
                'available_seats' => [
                    'nullable',
                    'integer',
                    'min:1',
                    'max:8',
                ],
            ]);


            /*
            |--------------------------------------------------------------------------
            | Selected city does not belong to selected state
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
                        'Selected city does not belong to selected state.'
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Additional Both Direction Time Validation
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
            | NEW: Convert Local Trip Date / Time To UTC
            |--------------------------------------------------------------------------
            |
            | Mobile sends:
            |
            | commute_date      = 2026-12-18
            | shift_start_time  = 10:00
            | timezone          = Asia/Kolkata
            |
            | Backend converts:
            |
            | 2026-12-18 10:00 Asia/Kolkata
            |
            | To:
            |
            | 2026-12-18 04:30:00 UTC
            |
            | The original local date/time is NOT changed.
            |
            */

            $homeToWorkUtc = null;

            $workToHomeUtc = null;


            /*
            |--------------------------------------------------------------------------
            | HOME -> WORK UTC
            |--------------------------------------------------------------------------
            */

            if (
                in_array(
                    $request->direction,
                    [
                        'home_to_work',
                        'both',
                    ],
                    true
                )
            ) {

                $homeToWorkUtc =
                    Carbon::createFromFormat(
                        'Y-m-d H:i',
                        $request->commute_date
                        . ' '
                        . $request->shift_start_time,
                        $request->timezone
                    )
                    ->utc();
            }


            /*
            |--------------------------------------------------------------------------
            | WORK -> HOME UTC
            |--------------------------------------------------------------------------
            */

            if (
                in_array(
                    $request->direction,
                    [
                        'work_to_home',
                        'both',
                    ],
                    true
                )
            ) {

                $workToHomeUtc =
                    Carbon::createFromFormat(
                        'Y-m-d H:i',
                        $request->commute_date
                        . ' '
                        . $request->shift_end_time,
                        $request->timezone
                    )
                    ->utc();
            }


            /*
            |--------------------------------------------------------------------------
            | Minimum 4 Hours Required Before Trip
            |--------------------------------------------------------------------------
            |
            | HOME -> WORK
            | shift_start_time must be at least 4 hours from current time
            |
            | WORK -> HOME
            | shift_end_time must be at least 4 hours from current time
            |
            */

            // $now = Carbon::now(
            //     config('app.timezone')
            // );


            /*
            |--------------------------------------------------------------------------
            | HOME -> WORK Minimum 4 Hours Required Before Trip
            |--------------------------------------------------------------------------
            */

            // if (
            //     in_array(
            //         $request->direction,
            //         [
            //             'home_to_work',
            //             'both',
            //         ],
            //         true
            //     )
            // ) {

            //     $shiftStartDateTime =
            //         Carbon::createFromFormat(
            //             'Y-m-d H:i',
            //             $request->commute_date
            //             . ' '
            //             . $request->shift_start_time,
            //             config('app.timezone')
            //         );


            //     $minimumAllowedTime =
            //         $now
            //             ->copy()
            //             ->addHours(4);


            //     if (
            //         $shiftStartDateTime
            //             ->lt(
            //                 $minimumAllowedTime
            //             )
            //     ) {

            //         return response()->json([

            //             'status' => false,

            //             'message' =>
            //                 'Home to Work trip must be scheduled at least 4 hours before shift start time.',

            //             'data' => [

            //                 'direction' =>
            //                     'home_to_work',

            //                 'current_time' =>
            //                     $now->format(
            //                         'Y-m-d H:i:s'
            //                     ),

            //                 'shift_start_time' =>
            //                     $shiftStartDateTime
            //                         ->format(
            //                             'Y-m-d H:i:s'
            //                         ),

            //                 'minimum_allowed_time' =>
            //                     $minimumAllowedTime
            //                         ->format(
            //                             'Y-m-d H:i:s'
            //                         ),
            //             ]

            //         ], 422);
            //     }
            // }


            /*
            |--------------------------------------------------------------------------
            | WORK -> HOME Minimum 4 Hours Required Before Trip
            |--------------------------------------------------------------------------
            */

            // if (
            //     in_array(
            //         $request->direction,
            //         [
            //             'work_to_home',
            //             'both',
            //         ],
            //         true
            //     )
            // ) {

            //     $shiftEndDateTime =
            //         Carbon::createFromFormat(
            //             'Y-m-d H:i',
            //             $request->commute_date
            //             . ' '
            //             . $request->shift_end_time,
            //             config('app.timezone')
            //         );


            //     $minimumAllowedTime =
            //         $now
            //             ->copy()
            //             ->addHours(4);


            //     if (
            //         $shiftEndDateTime
            //             ->lt(
            //                 $minimumAllowedTime
            //             )
            //     ) {

            //         return response()->json([

            //             'status' => false,

            //             'message' =>
            //                 'Work to Home trip must be scheduled at least 4 hours before shift end time.',

            //             'data' => [

            //                 'direction' =>
            //                     'work_to_home',

            //                 'current_time' =>
            //                     $now->format(
            //                         'Y-m-d H:i:s'
            //                     ),

            //                 'shift_end_time' =>
            //                     $shiftEndDateTime
            //                         ->format(
            //                             'Y-m-d H:i:s'
            //                         ),

            //                 'minimum_allowed_time' =>
            //                     $minimumAllowedTime
            //                         ->format(
            //                             'Y-m-d H:i:s'
            //                         ),
            //             ]

            //         ], 422);
            //     }
            // }


            /*
            |--------------------------------------------------------------------------
            | Seats
            |--------------------------------------------------------------------------
            */

            $seats =
                $request->available_seats
                ?? config(
                    'ridude.default_available_seats',
                    3
                );


            /*
            |--------------------------------------------------------------------------
            | Route Variables
            |--------------------------------------------------------------------------
            */

            $homeToWorkRoute = null;

            $workToHomeRoute = null;


            /*
            |--------------------------------------------------------------------------
            | Calculate HOME -> WORK
            |--------------------------------------------------------------------------
            |
            | Only when direction:
            | home_to_work
            | both
            |
            */

            if (
                in_array(
                    $request->direction,
                    [
                        'home_to_work',
                        'both',
                    ],
                    true
                )
            ) {

                $homeToWorkRoute =
                    $routeService->calculate(

                        (float)
                        $request->home_latitude,

                        (float)
                        $request->home_longitude,

                        (float)
                        $request->workplace_latitude,

                        (float)
                        $request->workplace_longitude
                    );


                if (
                    !$homeToWorkRoute['status']
                ) {

                    return response()->json([
                        'status' => false,

                        'message' =>
                            $homeToWorkRoute['message']
                            ?? 'Unable to calculate Home to Work route.',

                    ], 422);
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Calculate WORK -> HOME
            |--------------------------------------------------------------------------
            |
            | Only when direction:
            | work_to_home
            | both
            |
            */

            if (
                in_array(
                    $request->direction,
                    [
                        'work_to_home',
                        'both',
                    ],
                    true
                )
            ) {

                $workToHomeRoute =
                    $routeService->calculate(

                        (float)
                        $request->workplace_latitude,

                        (float)
                        $request->workplace_longitude,

                        (float)
                        $request->home_latitude,

                        (float)
                        $request->home_longitude
                    );


                if (
                    !$workToHomeRoute['status']
                ) {

                    return response()->json([
                        'status' => false,

                        'message' =>
                            $workToHomeRoute['message']
                            ?? 'Unable to calculate Work to Home route.',

                    ], 422);
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Start Transaction
            |--------------------------------------------------------------------------
            */

            DB::beginTransaction();


            /*
            |--------------------------------------------------------------------------
            | Driver Commute Settings
            |--------------------------------------------------------------------------
            */

            $settingsData = [

                'home_address' =>
                    $request->home_address,

                'home_latitude' =>
                    $request->home_latitude,

                'home_longitude' =>
                    $request->home_longitude,

                'state_id' =>
                    $request->state_id,

                'city_id' =>
                    $request->city_id,

                'workplace_name' =>
                    $request->workplace_name,

                'workplace_address' =>
                    $request->workplace_address,

                'workplace_latitude' =>
                    $request->workplace_latitude,

                'workplace_longitude' =>
                    $request->workplace_longitude,

                'shift_start_time' =>
                    in_array(
                        $request->direction,
                        ['home_to_work', 'both'],
                        true
                    )
                        ? $request->shift_start_time
                        : null,

                'shift_end_time' =>
                    in_array(
                        $request->direction,
                        ['work_to_home', 'both'],
                        true
                    )
                        ? $request->shift_end_time
                        : null,

                'available_seats' =>
                    $seats,

                'is_active' =>
                    true,

                'updated_at' =>
                    now(),
            ];


            /*
            * Save only relevant shift times.
            */

            if (
                in_array(
                    $request->direction,
                    [
                        'home_to_work',
                        'both',
                    ],
                    true
                )
            ) {

                $settingsData[
                    'shift_start_time'
                ] =
                    $request->shift_start_time;
            }


            if (
                in_array(
                    $request->direction,
                    [
                        'work_to_home',
                        'both',
                    ],
                    true
                )
            ) {

                $settingsData[
                    'shift_end_time'
                ] =
                    $request->shift_end_time;
            }


            DB::table(
                'driver_commute_settings'
            )
            ->updateOrInsert(

                [
                    'user_id' =>
                        $user->id,

                    'commute_date' =>
                        $request->commute_date,
                ],

                $settingsData
            );


            /*
            |--------------------------------------------------------------------------
            | HOME -> WORK Trip
            |--------------------------------------------------------------------------
            */

            if (
                in_array(
                    $request->direction,
                    [
                        'home_to_work',
                        'both',
                    ],
                    true
                )
            ) {

                $homeToWorkTime =
                    Carbon::createFromFormat(
                        'H:i',
                        $request->shift_start_time
                    )
                    ->format('H:i:s');


                DB::table('trips')
                    ->updateOrInsert(

                        [
                            'driver_id' =>
                                $user->id,

                            'trip_date' =>
                                $request->commute_date,

                            'direction' =>
                                'home_to_work',
                        ],

                        [
                            /*
                            * Original local departure time.
                            */
                            'departure_time' =>
                                $homeToWorkTime,


                            /*
                            |--------------------------------------------------------------------------
                            | NEW: UTC Departure
                            |--------------------------------------------------------------------------
                            */

                            'departure_utc' =>
                                $homeToWorkUtc
                                    ->format(
                                        'Y-m-d H:i:s'
                                    ),

                            /*
                            * Original mobile timezone.
                            */
                            'timezone' =>
                                $request->timezone,


                            /*
                            * Start
                            */
                            'start_name' =>
                                'Home',

                            'state_id' =>
                                $request->state_id,

                            'city_id' =>
                                $request->city_id,

                            'start_address' =>
                                $request->home_address,

                            'start_latitude' =>
                                $request->home_latitude,

                            'start_longitude' =>
                                $request->home_longitude,


                            /*
                            * Destination
                            */
                            'destination_name' =>
                                $request->workplace_name
                                ?? 'Work',

                            'destination_address' =>
                                $request->workplace_address,

                            'destination_latitude' =>
                                $request->workplace_latitude,

                            'destination_longitude' =>
                                $request->workplace_longitude,


                            /*
                            * Seats
                            */
                            'available_seats' =>
                                $seats,


                            /*
                            * Fare calculated rider-wise
                            */
                            'fare_per_rider' =>
                                0,


                            /*
                            * Google Route
                            */
                            'estimated_distance' =>
                                $homeToWorkRoute[
                                    'distance_miles'
                                ],

                            'estimated_duration_minutes' =>
                                $homeToWorkRoute[
                                    'duration_minutes'
                                ],

                            'route_polyline' =>
                                $homeToWorkRoute[
                                    'polyline'
                                ]
                                ?? null,


                            /*
                            * Status
                            */
                            'status' =>
                                'scheduled',

                            'updated_at' =>
                                now(),
                        ]
                    );
            }


            /*
            |--------------------------------------------------------------------------
            | WORK -> HOME Trip
            |--------------------------------------------------------------------------
            */

            if (
                in_array(
                    $request->direction,
                    [
                        'work_to_home',
                        'both',
                    ],
                    true
                )
            ) {

                $workToHomeTime =
                    Carbon::createFromFormat(
                        'H:i',
                        $request->shift_end_time
                    )
                    ->format('H:i:s');


                DB::table('trips')
                    ->updateOrInsert(

                        [
                            'driver_id' =>
                                $user->id,

                            'trip_date' =>
                                $request->commute_date,

                            'direction' =>
                                'work_to_home',
                        ],

                        [
                            /*
                            * Original local departure time.
                            */
                            'departure_time' =>
                                $workToHomeTime,


                            /*
                            |--------------------------------------------------------------------------
                            | NEW: UTC Departure
                            |--------------------------------------------------------------------------
                            */

                            'departure_utc' =>
                                $workToHomeUtc
                                    ->format(
                                        'Y-m-d H:i:s'
                                    ),

                            /*
                            * Original mobile timezone.
                            */
                            'timezone' =>
                                $request->timezone,


                            /*
                            * Start
                            */
                            'start_name' =>
                                $request->workplace_name
                                ?? 'Work',

                            'start_address' =>
                                $request->workplace_address,

                            'start_latitude' =>
                                $request->workplace_latitude,

                            'start_longitude' =>
                                $request->workplace_longitude,


                            /*
                            * Destination
                            */
                            'destination_name' =>
                                'Home',

                            'state_id' =>
                                $request->state_id,

                            'city_id' =>
                                $request->city_id,

                            'destination_address' =>
                                $request->home_address,

                            'destination_latitude' =>
                                $request->home_latitude,

                            'destination_longitude' =>
                                $request->home_longitude,


                            /*
                            * Seats
                            */
                            'available_seats' =>
                                $seats,


                            /*
                            * Rider-wise fare
                            */
                            'fare_per_rider' =>
                                0,


                            /*
                            * Google Route
                            */
                            'estimated_distance' =>
                                $workToHomeRoute[
                                    'distance_miles'
                                ],

                            'estimated_duration_minutes' =>
                                $workToHomeRoute[
                                    'duration_minutes'
                                ],

                            'route_polyline' =>
                                $workToHomeRoute[
                                    'polyline'
                                ]
                                ?? null,


                            /*
                            * Status
                            */
                            'status' =>
                                'scheduled',

                            'updated_at' =>
                                now(),
                        ]
                    );
            }


            /*
            |--------------------------------------------------------------------------
            | Remove Unselected Direction
            |--------------------------------------------------------------------------
            |
            | Example:
            |
            | Previously BOTH saved.
            | User changes selection to HOME -> WORK.
            |
            | Remove scheduled WORK -> HOME trip only when
            | there are no riders allocated to it.
            |
            */

            if (
                $request->direction
                !== 'both'
            ) {

                $oppositeDirection =
                    $request->direction
                    === 'home_to_work'

                        ? 'work_to_home'

                        : 'home_to_work';


                $oppositeTrip =
                    DB::table('trips')

                        ->where(
                            'driver_id',
                            $user->id
                        )

                        ->where(
                            'trip_date',
                            $request->commute_date
                        )

                        ->where(
                            'direction',
                            $oppositeDirection
                        )

                        ->where(
                            'status',
                            'scheduled'
                        )

                        ->first();


                if ($oppositeTrip) {

                    $hasRiders =
                        DB::table(
                            'trip_riders'
                        )

                        ->where(
                            'trip_id',
                            $oppositeTrip->id
                        )

                        ->where(
                            'booking_status',
                            '!=',
                            'cancelled'
                        )

                        ->exists();


                    /*
                    * Safe delete only if no rider allocated.
                    */
                    if (!$hasRiders) {

                        DB::table('trips')

                            ->where(
                                'id',
                                $oppositeTrip->id
                            )

                            ->delete();
                    }
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Commit
            |--------------------------------------------------------------------------
            */

            DB::commit();


            /*
            |--------------------------------------------------------------------------
            | Get Only Selected Trips
            |--------------------------------------------------------------------------
            */

            $tripQuery =
                DB::table('trips')

                    ->where(
                        'driver_id',
                        $user->id
                    )

                    ->where(
                        'trip_date',
                        $request->commute_date
                    );


            if (
                $request->direction
                === 'home_to_work'
            ) {

                $tripQuery->where(
                    'direction',
                    'home_to_work'
                );

            } elseif (
                $request->direction
                === 'work_to_home'
            ) {

                $tripQuery->where(
                    'direction',
                    'work_to_home'
                );

            } else {

                $tripQuery->whereIn(
                    'direction',
                    [
                        'home_to_work',
                        'work_to_home',
                    ]
                );
            }


            $trips =
                $tripQuery

                    ->orderBy(
                        'departure_time'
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
                    'Commute plan saved successfully.',

                'data' => [

                    'direction' =>
                        $request->direction,

                    'trips' =>
                        $trips,

                    'home_to_work_route' =>
                        $homeToWorkRoute
                        ? [
                            'distance_miles' =>
                                $homeToWorkRoute[
                                    'distance_miles'
                                ],

                            'duration_minutes' =>
                                $homeToWorkRoute[
                                    'duration_minutes'
                                ],
                        ]
                        : null,

                    'work_to_home_route' =>
                        $workToHomeRoute
                        ? [
                            'distance_miles' =>
                                $workToHomeRoute[
                                    'distance_miles'
                                ],

                            'duration_minutes' =>
                                $workToHomeRoute[
                                    'duration_minutes'
                                ],
                        ]
                        : null,
                ]
            ]);


        } catch (
            ValidationException $e
        ) {

            return response()->json([

                'status' =>
                    false,

                'message' =>
                    'Validation failed.',

                'errors' =>
                    $e->errors(),

            ], 422);


        } catch (
            Throwable $e
        ) {

            if (
                DB::transactionLevel()
                > 0
            ) {

                DB::rollBack();
            }


            return response()->json([

                'status' =>
                    false,

                'message' =>
                    'Unable to save commute plan.',

                'error' =>
                    $e->getMessage(),

            ], 500);
        }
    }


    public function editCommuteTrip(
    Request $request,
    DriverRouteService $routeService
    ) {
        try {

            $user =
                $request->user();


            /*
            |--------------------------------------------------------------------------
            | Driver Check
            |--------------------------------------------------------------------------
            */

            if (
                !$user ||
                $user->role !== 'driver'
            ) {

                return response()->json([
                    'status' => false,
                    'message' => 'Driver access only.',
                ], 403);
            }


            /*
            |--------------------------------------------------------------------------
            | Validation
            |--------------------------------------------------------------------------
            */

            $request->validate([

                'trip_id' => [
                    'required',
                    'integer',
                    'exists:trips,id',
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

                'home_address' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'home_latitude' => [
                    'required',
                    'numeric',
                    'between:-90,90',
                ],

                'home_longitude' => [
                    'required',
                    'numeric',
                    'between:-180,180',
                ],

                'workplace_name' => [
                    'nullable',
                    'string',
                    'max:150',
                ],

                'workplace_address' => [
                    'required',
                    'string',
                    'max:255',
                ],

                'workplace_latitude' => [
                    'required',
                    'numeric',
                    'between:-90,90',
                ],

                'workplace_longitude' => [
                    'required',
                    'numeric',
                    'between:-180,180',
                ],

                'commute_date' => [
                    'required',
                    'date',
                    'after_or_equal:today',
                ],

                'shift_time' => [
                    'required',
                    'date_format:H:i',
                ],

                'available_seats' => [
                    'required',
                    'integer',
                    'min:1',
                    'max:8',
                ],
            ]);


            /*
            |--------------------------------------------------------------------------
            | Trip
            |--------------------------------------------------------------------------
            */

            $trip =
                DB::table('trips')

                ->where(
                    'id',
                    $request->trip_id
                )

                ->where(
                    'driver_id',
                    $user->id
                )

                ->first();


            if (!$trip) {

                return response()->json([
                    'status' => false,
                    'message' => 'Trip not found.',
                ], 404);
            }


            /*
            |--------------------------------------------------------------------------
            | Only Scheduled Trip
            |--------------------------------------------------------------------------
            */

            if (
                $trip->status !== 'scheduled'
            ) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Only scheduled trips can be edited.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | 4 Hour Restriction
            |--------------------------------------------------------------------------
            |
            | Check CURRENT saved trip UTC time.
            |
            */

            if (
                empty(
                    $trip->departure_utc
                )
            ) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Trip UTC departure time not found.',
                ], 422);
            }


            $existingTripDateTime =
                Carbon::parse(
                    $trip->departure_utc,
                    config('app.timezone')
                );


            $now =
                Carbon::now(
                    config('app.timezone')
                );


            $editDeadline =
                $existingTripDateTime
                    ->copy()
                    ->subHours(4);


            if (
                $now->greaterThanOrEqualTo(
                    $editDeadline
                )
            ) {

                return response()->json([
                    'status' => false,

                    'message' =>
                        'Trip cannot be edited within 4 hours of departure.',

                    'data' => [
                        'trip_time' =>
                            $existingTripDateTime
                                ->format('Y-m-d H:i:s'),

                        'edit_deadline' =>
                            $editDeadline
                                ->format('Y-m-d H:i:s'),
                    ],

                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Rider Check
            |--------------------------------------------------------------------------
            |
            | Once rider allocated, driver cannot edit trip.
            |
            */

            $hasRiders =
                DB::table('trip_riders')

                ->where(
                    'trip_id',
                    $trip->id
                )

                ->where(
                    'booking_status',
                    '!=',
                    'cancelled'
                )

                ->exists();


            if ($hasRiders) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Trip cannot be edited because riders are already allocated.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | City / State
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
            | New Trip Date / Time
            |--------------------------------------------------------------------------
            |
            | Mobile sends local:
            |
            | commute_date = 2026-12-18
            | shift_time   = 16:00
            | timezone     = Asia/Kolkata
            |
            | First create datetime using mobile timezone.
            |
            */

            $newTripDateTime =
                Carbon::createFromFormat(
                    'Y-m-d H:i',
                    $request->commute_date
                    . ' '
                    . $request->shift_time,
                    $request->timezone
                );


            /*
            |--------------------------------------------------------------------------
            | NEW: Convert New Trip Time To UTC
            |--------------------------------------------------------------------------
            */

            $newTripUtc =
                $newTripDateTime
                    ->copy()
                    ->utc();


            /*
            |--------------------------------------------------------------------------
            | Check New Trip Time Is Future
            |--------------------------------------------------------------------------
            |
            | App timezone is UTC:
            |
            | config/app.php
            | 'timezone' => 'UTC'
            |
            */

            if (
                $newTripUtc
                    ->lessThanOrEqualTo($now)
            ) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Trip date and time must be in the future.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Calculate Route Based On Existing Direction
            |--------------------------------------------------------------------------
            */

            if (
                $trip->direction === 'home_to_work'
            ) {

                $route =
                    $routeService->calculate(

                        (float)
                        $request->home_latitude,

                        (float)
                        $request->home_longitude,

                        (float)
                        $request->workplace_latitude,

                        (float)
                        $request->workplace_longitude
                    );

            } elseif (
                $trip->direction === 'work_to_home'
            ) {

                $route =
                    $routeService->calculate(

                        (float)
                        $request->workplace_latitude,

                        (float)
                        $request->workplace_longitude,

                        (float)
                        $request->home_latitude,

                        (float)
                        $request->home_longitude
                    );

            } else {

                return response()->json([
                    'status' => false,
                    'message' => 'Invalid trip direction.',
                ], 422);
            }


            if (
                !$route['status']
            ) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        $route['message']
                        ?? 'Unable to calculate route.',
                ], 422);
            }


            DB::beginTransaction();


            /*
            |--------------------------------------------------------------------------
            | Update Trip
            |--------------------------------------------------------------------------
            */

            if (
                $trip->direction === 'home_to_work'
            ) {

                $tripData = [

                    'state_id' =>
                        $request->state_id,

                    'city_id' =>
                        $request->city_id,

                    'trip_date' =>
                        $request->commute_date,

                    'departure_time' =>
                        Carbon::createFromFormat(
                            'H:i',
                            $request->shift_time
                        )->format('H:i:s'),


                    /*
                    |--------------------------------------------------------------------------
                    | NEW: UTC Departure
                    |--------------------------------------------------------------------------
                    */

                    'departure_utc' =>
                        $newTripUtc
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


                    'start_name' =>
                        'Home',

                    'start_address' =>
                        $request->home_address,

                    'start_latitude' =>
                        $request->home_latitude,

                    'start_longitude' =>
                        $request->home_longitude,

                    'destination_name' =>
                        $request->workplace_name
                        ?? 'Work',

                    'destination_address' =>
                        $request->workplace_address,

                    'destination_latitude' =>
                        $request->workplace_latitude,

                    'destination_longitude' =>
                        $request->workplace_longitude,

                    'available_seats' =>
                        $request->available_seats,

                    'estimated_distance' =>
                        $route['distance_miles'],

                    'estimated_duration_minutes' =>
                        $route['duration_minutes'],

                    'route_polyline' =>
                        $route['polyline']
                        ?? null,

                    'updated_at' =>
                        now(),
                ];

            } else {

                $tripData = [

                    'state_id' =>
                        $request->state_id,

                    'city_id' =>
                        $request->city_id,

                    'trip_date' =>
                        $request->commute_date,

                    'departure_time' =>
                        Carbon::createFromFormat(
                            'H:i',
                            $request->shift_time
                        )->format('H:i:s'),


                    /*
                    |--------------------------------------------------------------------------
                    | NEW: UTC Departure
                    |--------------------------------------------------------------------------
                    */

                    'departure_utc' =>
                        $newTripUtc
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


                    'start_name' =>
                        $request->workplace_name
                        ?? 'Work',

                    'start_address' =>
                        $request->workplace_address,

                    'start_latitude' =>
                        $request->workplace_latitude,

                    'start_longitude' =>
                        $request->workplace_longitude,

                    'destination_name' =>
                        'Home',

                    'destination_address' =>
                        $request->home_address,

                    'destination_latitude' =>
                        $request->home_latitude,

                    'destination_longitude' =>
                        $request->home_longitude,

                    'available_seats' =>
                        $request->available_seats,

                    'estimated_distance' =>
                        $route['distance_miles'],

                    'estimated_duration_minutes' =>
                        $route['duration_minutes'],

                    'route_polyline' =>
                        $route['polyline']
                        ?? null,

                    'updated_at' =>
                        now(),
                ];
            }


            DB::table('trips')

                ->where(
                    'id',
                    $trip->id
                )

                ->update(
                    $tripData
                );


            /*
            |--------------------------------------------------------------------------
            | Update Commute Settings
            |--------------------------------------------------------------------------
            */

            /*
            |--------------------------------------------------------------------------
            | Update Driver Commute Settings
            |--------------------------------------------------------------------------
            |
            | There must be only one commute setting per:
            |
            | user_id + commute_date
            |
            | Therefore, when the trip date changes, we must NOT simply change
            | the old settings row's commute_date because the target date may
            | already have its own settings row.
            |
            | Instead:
            |
            | 1. Create/update settings for the NEW commute date.
            | 2. Update only the relevant direction time.
            | 3. Clean the OLD date settings if required.
            |
            */

            $oldCommuteDate =
                $trip->trip_date;


            /*
            |--------------------------------------------------------------------------
            | Find Settings For New Date
            |--------------------------------------------------------------------------
            */

            $newSettings =
                DB::table(
                    'driver_commute_settings'
                )

                ->where(
                    'user_id',
                    $user->id
                )

                ->where(
                    'commute_date',
                    $request->commute_date
                )

                ->first();


            /*
            |--------------------------------------------------------------------------
            | Base Settings Data
            |--------------------------------------------------------------------------
            */

            $settingsData = [

                'home_address' =>
                    $request->home_address,

                'home_latitude' =>
                    $request->home_latitude,

                'home_longitude' =>
                    $request->home_longitude,

                'state_id' =>
                    $request->state_id,

                'city_id' =>
                    $request->city_id,

                'workplace_name' =>
                    $request->workplace_name,

                'workplace_address' =>
                    $request->workplace_address,

                'workplace_latitude' =>
                    $request->workplace_latitude,

                'workplace_longitude' =>
                    $request->workplace_longitude,

                'available_seats' =>
                    $request->available_seats,

                'is_active' =>
                    true,

                'updated_at' =>
                    now(),
            ];


            /*
            |--------------------------------------------------------------------------
            | Direction Specific Shift Time
            |--------------------------------------------------------------------------
            */

            if (
                $trip->direction === 'home_to_work'
            ) {

                $settingsData[
                    'shift_start_time'
                ] =
                    $request->shift_time;

            } elseif (
                $trip->direction === 'work_to_home'
            ) {

                $settingsData[
                    'shift_end_time'
                ] =
                    $request->shift_time;
            }


            /*
            |--------------------------------------------------------------------------
            | Update Existing New-Date Settings
            |--------------------------------------------------------------------------
            */

            if ($newSettings) {

                DB::table(
                    'driver_commute_settings'
                )

                ->where(
                    'id',
                    $newSettings->id
                )

                ->update(
                    $settingsData
                );

            } else {

                /*
                |--------------------------------------------------------------------------
                | Create New-Date Settings
                |--------------------------------------------------------------------------
                */

                $settingsData[
                    'user_id'
                ] =
                    $user->id;

                $settingsData[
                    'commute_date'
                ] =
                    $request->commute_date;

                $settingsData[
                    'created_at'
                ] =
                    now();


                /*
                * Set the opposite direction time to NULL
                * because this is a new settings row.
                */

                if (
                    $trip->direction === 'home_to_work'
                ) {

                    $settingsData[
                        'shift_end_time'
                    ] =
                        null;

                } else {

                    $settingsData[
                        'shift_start_time'
                    ] =
                        null;
                }


                DB::table(
                    'driver_commute_settings'
                )

                ->insert(
                    $settingsData
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Clean Old Date Settings
            |--------------------------------------------------------------------------
            |
            | Only required when trip date changed.
            |
            */

            if (
                $oldCommuteDate
                !==
                $request->commute_date
            ) {

                $oldSettings =
                    DB::table(
                        'driver_commute_settings'
                    )

                    ->where(
                        'user_id',
                        $user->id
                    )

                    ->where(
                        'commute_date',
                        $oldCommuteDate
                    )

                    ->first();


                if ($oldSettings) {

                    /*
                    |--------------------------------------------------------------------------
                    | Check Remaining Trips On Old Date
                    |--------------------------------------------------------------------------
                    |
                    | Important:
                    | The current trip has already been moved to the new date.
                    |
                    */

                    $remainingHomeToWork =
                        DB::table('trips')

                        ->where(
                            'driver_id',
                            $user->id
                        )

                        ->where(
                            'trip_date',
                            $oldCommuteDate
                        )

                        ->where(
                            'direction',
                            'home_to_work'
                        )

                        ->whereIn(
                            'status',
                            [
                                'scheduled',
                                'active',
                            ]
                        )

                        ->exists();


                    $remainingWorkToHome =
                        DB::table('trips')

                        ->where(
                            'driver_id',
                            $user->id
                        )

                        ->where(
                            'trip_date',
                            $oldCommuteDate
                        )

                        ->where(
                            'direction',
                            'work_to_home'
                        )

                        ->whereIn(
                            'status',
                            [
                                'scheduled',
                                'active',
                            ]
                        )

                        ->exists();


                    /*
                    |--------------------------------------------------------------------------
                    | No Active/Scheduled Trips Remain On Old Date
                    |--------------------------------------------------------------------------
                    */

                    if (
                        !$remainingHomeToWork
                        &&
                        !$remainingWorkToHome
                    ) {

                        DB::table(
                            'driver_commute_settings'
                        )

                        ->where(
                            'id',
                            $oldSettings->id
                        )

                        ->update([

                            'shift_start_time' =>
                                null,

                            'shift_end_time' =>
                                null,

                            'is_active' =>
                                false,

                            'updated_at' =>
                                now(),
                        ]);

                    } else {

                        /*
                        |--------------------------------------------------------------------------
                        | At Least One Direction Still Exists On Old Date
                        |--------------------------------------------------------------------------
                        */

                        $oldUpdate = [

                            'is_active' =>
                                true,

                            'updated_at' =>
                                now(),
                        ];


                        if (
                            !$remainingHomeToWork
                        ) {

                            $oldUpdate[
                                'shift_start_time'
                            ] =
                                null;
                        }


                        if (
                            !$remainingWorkToHome
                        ) {

                            $oldUpdate[
                                'shift_end_time'
                            ] =
                                null;
                        }


                        DB::table(
                            'driver_commute_settings'
                        )

                        ->where(
                            'id',
                            $oldSettings->id
                        )

                        ->update(
                            $oldUpdate
                        );
                    }
                }
            }


            DB::commit();


            return response()->json([

                'status' =>
                    true,

                'message' =>
                    'Driver commute trip updated successfully.',

                'data' => [

                    'trip_id' =>
                        $trip->id,

                    'direction' =>
                        $trip->direction,

                    'commute_date' =>
                        $request->commute_date,

                    'shift_time' =>
                        $request->shift_time,

                    'available_seats' =>
                        (int)
                        $request->available_seats,

                    'distance_miles' =>
                        $route[
                            'distance_miles'
                        ],

                    'duration_minutes' =>
                        $route[
                            'duration_minutes'
                        ],
                ],

            ], 200);


        } catch (
            ValidationException $e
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
                'message' =>
                    'Unable to update commute trip.',
                'error' =>
                    $e->getMessage(),
            ], 500);
        }
    }


    /** Cancel Ride
     *   scheduled only
     *   +
     *   more than 4 hours before departure
     *   +
     *   NO allocated rider
     */

    public function cancelCommuteTrip(
    Request $request
    ) {
        try {

            $user =
                $request->user();


            /*
            |--------------------------------------------------------------------------
            | Driver Check
            |--------------------------------------------------------------------------
            */

            if (
                !$user ||
                $user->role !== 'driver'
            ) {

                return response()->json([
                    'status' => false,
                    'message' => 'Driver access only.',
                ], 403);
            }


            /*
            |--------------------------------------------------------------------------
            | Validation
            |--------------------------------------------------------------------------
            */

            $request->validate([

                'trip_id' => [
                    'required',
                    'integer',
                    'exists:trips,id',
                ],
            ]);


            DB::beginTransaction();


            /*
            |--------------------------------------------------------------------------
            | Trip
            |--------------------------------------------------------------------------
            */

            $trip =
                DB::table('trips')

                ->where(
                    'id',
                    $request->trip_id
                )

                ->where(
                    'driver_id',
                    $user->id
                )

                ->lockForUpdate()

                ->first();


            if (!$trip) {

                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'message' => 'Trip not found.',
                ], 404);
            }


            /*
            |--------------------------------------------------------------------------
            | Status Check
            |--------------------------------------------------------------------------
            */

            if (
                $trip->status === 'cancelled'
            ) {

                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Trip is already cancelled.',
                ], 422);
            }


            if (
                $trip->status !== 'scheduled'
            ) {

                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Only scheduled trips can be cancelled.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | 4 Hour Restriction
            |--------------------------------------------------------------------------
            */

            $tripDateTime =
                Carbon::createFromFormat(
                    'Y-m-d H:i:s',
                    $trip->trip_date
                    . ' '
                    . $trip->departure_time,
                    config('app.timezone')
                );


            $now =
                Carbon::now(
                    config('app.timezone')
                );


            $cancelDeadline =
                $tripDateTime
                    ->copy()
                    ->subHours(4);


            if (
                $now->greaterThanOrEqualTo(
                    $cancelDeadline
                )
            ) {

                DB::rollBack();

                return response()->json([

                    'status' =>
                        false,

                    'message' =>
                        'Trip cannot be cancelled within 4 hours of departure.',

                    'data' => [

                        'trip_time' =>
                            $tripDateTime
                                ->format(
                                    'Y-m-d H:i:s'
                                ),

                        'cancel_deadline' =>
                            $cancelDeadline
                                ->format(
                                    'Y-m-d H:i:s'
                                ),
                    ],

                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Rider Check
            |--------------------------------------------------------------------------
            |
            | If rider already allocated:
            | driver cannot cancel trip.
            |
            */

            $hasRiders =
                DB::table(
                    'trip_riders'
                )

                ->where(
                    'trip_id',
                    $trip->id
                )

                ->where(
                    'booking_status',
                    '!=',
                    'cancelled'
                )

                ->exists();


            if ($hasRiders) {

                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Trip cannot be cancelled because riders are already allocated.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Cancel Trip
            |--------------------------------------------------------------------------
            */

            DB::table('trips')

                ->where(
                    'id',
                    $trip->id
                )

                ->update([

                    'status' =>
                        'cancelled',

                    'updated_at' =>
                        now(),
                ]);


            /*
            |--------------------------------------------------------------------------
            | Update Commute Settings
            |--------------------------------------------------------------------------
            */

            $settings =
                DB::table(
                    'driver_commute_settings'
                )

                ->where(
                    'user_id',
                    $user->id
                )

                ->where(
                    'commute_date',
                    $trip->trip_date
                )

                ->first();


            if ($settings) {

                if (
                    $trip->direction
                    === 'home_to_work'
                ) {

                    DB::table(
                        'driver_commute_settings'
                    )

                    ->where(
                        'id',
                        $settings->id
                    )

                    ->update([
                        'shift_start_time' =>
                            null,

                        'updated_at' =>
                            now(),
                    ]);

                } elseif (
                    $trip->direction
                    === 'work_to_home'
                ) {

                    DB::table(
                        'driver_commute_settings'
                    )

                    ->where(
                        'id',
                        $settings->id
                    )

                    ->update([
                        'shift_end_time' =>
                            null,

                        'updated_at' =>
                            now(),
                    ]);
                }


                /*
                |--------------------------------------------------------------------------
                | Check Any Scheduled Direction Still Exists
                |--------------------------------------------------------------------------
                */

                $remainingTrip =
                    DB::table('trips')

                    ->where(
                        'driver_id',
                        $user->id
                    )

                    ->where(
                        'trip_date',
                        $trip->trip_date
                    )

                    ->where(
                        'status',
                        'scheduled'
                    )

                    ->exists();


                /*
                * If both directions cancelled,
                * deactivate commute setting.
                */

                if (!$remainingTrip) {

                    DB::table(
                        'driver_commute_settings'
                    )

                    ->where(
                        'id',
                        $settings->id
                    )

                    ->update([

                        'is_active' =>
                            false,

                        'updated_at' =>
                            now(),
                    ]);
                }
            }


            DB::commit();


            /*
            |--------------------------------------------------------------------------
            | Driver Trip Cancelled Notification
            |--------------------------------------------------------------------------
            */

            if (!empty($user->fcm_token)) {

                try {

                    $firebase =
                        new FirebaseNotificationController();

                    $firebase->sendSingleNotification(
                        'Trip Cancelled',
                        'Your scheduled trip has been cancelled successfully.',
                        '',
                        $user->device_type ?? 'android',
                        'trip_detail',
                        (string) $trip->id,
                        $user->fcm_token
                    );

                } catch (\Throwable $e) {

                    \Log::error(
                        'Driver trip cancellation notification failed.',
                        [
                            'trip_id' =>
                                $trip->id,

                            'driver_id' =>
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
                    'Driver commute trip cancelled successfully.',

                'data' => [

                    'trip_id' =>
                        $trip->id,

                    'direction' =>
                        $trip->direction,

                    'status' =>
                        'cancelled',
                ],

            ], 200);


        } catch (
            ValidationException $e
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


        } catch (
            Throwable $e
        ) {

            if (
                DB::transactionLevel() > 0
            ) {
                DB::rollBack();
            }


            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to cancel commute trip.',
                'error' =>
                    $e->getMessage(),
            ], 500);
        }
    }

    private function getHomeToWorkStartTimeData(
    $trip,
    $riders
): array {

    $response = [
        'start_trip_time' =>
            null,

        'start_trip_message' =>
            null,

        'total_buffer_minutes' =>
            null,

        'total_required_minutes' =>
            null,
    ];


    if (
        $trip->direction
        !== 'home_to_work'
        ||
        empty(
            $trip->estimated_duration_minutes
        )
    ) {

        return $response;
    }


    /*
    |--------------------------------------------------------------------------
    | Driver Original Route Duration
    |--------------------------------------------------------------------------
    */

    $driverDuration =
        (float)
        $trip->estimated_duration_minutes;


    /*
    |--------------------------------------------------------------------------
    | Buffer 1 - Rush Hour
    |--------------------------------------------------------------------------
    */

    $rushHourBuffer =
        $driverDuration
        * 0.35;


    /*
    |--------------------------------------------------------------------------
    | Buffer 2 - Arrive 10 Minutes Early
    |--------------------------------------------------------------------------
    */

    $arrivalBuffer =
        10;


    /*
    |--------------------------------------------------------------------------
    | Buffer 3 - 5 Minutes Per Rider
    |--------------------------------------------------------------------------
    */

    $riderCount =
        $riders
            ->where(
                'booking_status',
                'confirmed'
            )
            ->count();


    $riderBuffer =
        $riderCount
        * 5;


    /*
    |--------------------------------------------------------------------------
    | Total Buffer
    |--------------------------------------------------------------------------
    */

    $totalBuffer =
        $rushHourBuffer
        +
        $arrivalBuffer
        +
        $riderBuffer;


    /*
    |--------------------------------------------------------------------------
    | Total Required Minutes
    |--------------------------------------------------------------------------
    */

    $totalRequiredMinutes =
        (int)
        round(
            $driverDuration
            +
            $totalBuffer
        );


    /*
    |--------------------------------------------------------------------------
    | Shift Start Date Time
    |--------------------------------------------------------------------------
    */

    $shiftStartDateTime =
        Carbon::createFromFormat(
            'Y-m-d H:i:s',
            $trip->trip_date
            . ' '
            . $trip->departure_time,
            $trip->timezone
            ?? config('app.timezone')
        );


    /*
    |--------------------------------------------------------------------------
    | Driver Must Leave At
    |--------------------------------------------------------------------------
    */

    $startTripDateTime =
        $shiftStartDateTime
            ->copy()
            ->subMinutes(
                $totalRequiredMinutes
            );


    return [

        'start_trip_time' =>
            $startTripDateTime
                ->format(
                    'h:i A'
                ),

        'start_trip_message' =>
            'You need to leave by '
            . $startTripDateTime
                ->format(
                    'h:i A'
                )
            . ' to arrive at work on time.',

        'total_buffer_minutes' =>
            round(
                $totalBuffer,
                1
            ),

        'total_required_minutes' =>
            $totalRequiredMinutes,
    ];
}

    public function myTrips(Request $request)
    {
        try {

            $user =
                $request->user();


            /*
            |--------------------------------------------------------------------------
            | Driver Check
            |--------------------------------------------------------------------------
            */

            if (
                !$user
                ||
                $user->role !== 'driver'
            ) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Driver access only.',
                ], 403);
            }


            /*
            |--------------------------------------------------------------------------
            | Current Date / Time
            |--------------------------------------------------------------------------
            */

            $now =
                Carbon::now(
                    config('app.timezone')
                );

            $today =
                $now->toDateString();

            $currentTime =
                $now->format('H:i:s');


            /*
            |--------------------------------------------------------------------------
            | Base Query
            |--------------------------------------------------------------------------
            */

            $baseQuery =
                DB::table('trips as t')

                    ->where(
                        't.driver_id',
                        $user->id
                    )

                    ->select(

                        't.id as trip_id',

                        't.trip_date',

                        't.direction',

                        't.departure_time',

                        't.timezone',

                        't.start_address',

                        't.start_latitude',

                        't.start_longitude',

                        't.destination_address',

                        't.destination_latitude',

                        't.destination_longitude',

                        't.available_seats',

                        't.status',

                        't.started_at',

                        't.completed_at',

                        't.estimated_distance',

                        't.estimated_duration_minutes',

                        't.created_at'
                    );


            /*
            |--------------------------------------------------------------------------
            | Upcoming Trips
            |--------------------------------------------------------------------------
            |
            | Active:
            | - only today's active trip
            |
            | Scheduled:
            | - future date
            | - OR today with departure time >= current time
            |
            */

            $upcoming =
                (clone $baseQuery)

                    ->whereIn(
                        't.status',
                        [
                            'scheduled',
                            'active',
                        ]
                    )

                    ->where(function ($query) use (
                        $today,
                        $currentTime
                    ) {

                        /*
                        |--------------------------------------------------------------------------
                        | Today's Active Trip
                        |--------------------------------------------------------------------------
                        */

                        $query
                            ->where(function ($activeQuery) use (
                                $today
                            ) {

                                $activeQuery
                                    ->where(
                                        't.status',
                                        'active'
                                    )

                                    ->whereDate(
                                        't.trip_date',
                                        $today
                                    );
                            })


                            /*
                            |--------------------------------------------------------------------------
                            | Scheduled Upcoming Trips
                            |--------------------------------------------------------------------------
                            */

                            ->orWhere(function ($scheduledQuery) use (
                                $today,
                                $currentTime
                            ) {

                                $scheduledQuery
                                    ->where(
                                        't.status',
                                        'scheduled'
                                    )

                                    ->where(function ($dateQuery) use (
                                        $today,
                                        $currentTime
                                    ) {

                                        /*
                                        | Future Date
                                        */

                                        $dateQuery
                                            ->whereDate(
                                                't.trip_date',
                                                '>',
                                                $today
                                            )


                                            /*
                                            | Today's Future Trip
                                            */

                                            ->orWhere(function ($todayQuery) use (
                                                $today,
                                                $currentTime
                                            ) {

                                                $todayQuery
                                                    ->whereDate(
                                                        't.trip_date',
                                                        $today
                                                    )

                                                    ->whereTime(
                                                        't.departure_time',
                                                        '>=',
                                                        $currentTime
                                                    );
                                            });
                                    });
                            });
                    })

                    ->orderBy(
                        't.trip_date',
                        'asc'
                    )

                    ->orderBy(
                        't.departure_time',
                        'asc'
                    )

                    ->get();

            


            /*
            |--------------------------------------------------------------------------
            | Completed Trips
            |--------------------------------------------------------------------------
            */

            $completed =
                (clone $baseQuery)

                    ->where(
                        't.status',
                        'completed'
                    )

                    ->orderByDesc(
                        't.trip_date'
                    )

                    ->orderByDesc(
                        't.departure_time'
                    )

                    ->get();


            /*
            |--------------------------------------------------------------------------
            | Cancelled Trips
            |--------------------------------------------------------------------------
            */

            $cancelled =
                (clone $baseQuery)

                    ->where(
                        't.status',
                        'cancelled'
                    )

                    ->orderByDesc(
                        't.trip_date'
                    )

                    ->orderByDesc(
                        't.departure_time'
                    )

                    ->get();


            /*
            |--------------------------------------------------------------------------
            | Attach Rider Data + Permissions
            |--------------------------------------------------------------------------
            */

            $prepareTrips =
                function ($trips) use ($now) {

                    return $trips
                        ->map(
                            function ($trip) use ($now) {

                                /*
                                |--------------------------------------------------------------------------
                                | Riders
                                |--------------------------------------------------------------------------
                                */

                                $riders =
                                    DB::table(
                                        'trip_riders as tr'
                                    )

                                        ->join(
                                            'users as rider',
                                            'rider.id',
                                            '=',
                                            'tr.rider_id'
                                        )

                                        ->leftJoin(
                                            'rider_profiles as rp',
                                            'rp.user_id',
                                            '=',
                                            'rider.id'
                                        )

                                        ->where(
                                            'tr.trip_id',
                                            $trip->trip_id
                                        )

                                        ->where(
                                            'tr.booking_status',
                                            '!=',
                                            'cancelled'
                                        )

                                        ->orderBy(
                                            'tr.stop_order'
                                        )

                                        ->select(

                                            'tr.id as trip_rider_id',

                                            'rider.id as rider_id',

                                            'rider.full_name',

                                            'rp.profile_photo',

                                            'tr.pickup_address',

                                          //  'tr.pickup_latitude',

                                          //  'tr.pickup_longitude',

                                            'tr.dropoff_address',

                                          //  'tr.dropoff_latitude',

                                          //  'tr.dropoff_longitude',

                                           // 'tr.estimated_pickup_time',

                                           // 'tr.stop_order',

                                            'tr.booking_status',

                                            'tr.allocation_status',

                                            'tr.ride_status',

                                            'tr.fare_amount'
                                        )

                                        ->get();


                                /*
                                |--------------------------------------------------------------------------
                                | Permission Defaults
                                |--------------------------------------------------------------------------
                                */

                                $canEdit =
                                    false;

                                $canCancel =
                                    false;

                                $editReason =
                                    null;

                                $cancelReason =
                                    null;


                                /*
                                |--------------------------------------------------------------------------
                                | Edit / Cancel Permissions
                                |--------------------------------------------------------------------------
                                */

                                if (
                                    $trip->status
                                    !== 'scheduled'
                                ) {

                                    $editReason =
                                        'Only scheduled trips can be edited.';

                                    $cancelReason =
                                        'Only scheduled trips can be cancelled.';

                                } else {

                                    $tripDateTime =
                                        Carbon::createFromFormat(
                                            'Y-m-d H:i:s',
                                            $trip->trip_date
                                            . ' '
                                            . $trip->departure_time,
                                            config('app.timezone')
                                        );


                                    $lockTime =
                                        $tripDateTime
                                            ->copy()
                                            ->subHours(4);


                                    $hasAllocatedRiders =
                                        DB::table(
                                            'trip_riders'
                                        )

                                            ->where(
                                                'trip_id',
                                                $trip->trip_id
                                            )

                                            ->where(
                                                'booking_status',
                                                '!=',
                                                'cancelled'
                                            )

                                            ->whereIn(
                                                'allocation_status',
                                                [
                                                    'allocated',
                                                    'finalized',
                                                ]
                                            )

                                            ->exists();


                                    if (
                                        $hasAllocatedRiders
                                    ) {

                                        $editReason =
                                            'Trip cannot be edited because riders are already allocated.';

                                        $cancelReason =
                                            'Trip cannot be cancelled because riders are already allocated.';

                                    } elseif (
                                        $now
                                            ->greaterThanOrEqualTo(
                                                $lockTime
                                            )
                                    ) {

                                        $editReason =
                                            'Trip cannot be edited within 4 hours of departure.';

                                        $cancelReason =
                                            'Trip cannot be cancelled within 4 hours of departure.';

                                    } else {

                                        $canEdit =
                                            true;

                                        $canCancel =
                                            true;
                                    }
                                }


                                /*
                                |--------------------------------------------------------------------------
                                | Seat Information
                                |--------------------------------------------------------------------------
                                */

                                $seatsFilled =
                                    $riders
                                        ->where(
                                            'booking_status',
                                            'confirmed'
                                        )
                                        ->count();


                                $seatsAvailable =
                                    max(
                                        0,
                                        (int)
                                        $trip->available_seats
                                        -
                                        $seatsFilled
                                    );


                                /*
                                |--------------------------------------------------------------------------
                                | Add Extra Data
                                |--------------------------------------------------------------------------
                                */

                                $trip->permissions = [

                                    'can_edit' =>
                                        $canEdit,

                                    'can_cancel' =>
                                        $canCancel,

                                    'edit_reason' =>
                                        $editReason,

                                    'cancel_reason' =>
                                        $cancelReason,
                                ];


                                $trip->riders =
                                    $riders;


                                $trip->seats_filled =
                                    $seatsFilled;


                                $trip->seats_available =
                                    $seatsAvailable;


                                /*
|--------------------------------------------------------------------------
| Home To Work Start Time
|--------------------------------------------------------------------------
*/

$startTimeData =
    $this->getHomeToWorkStartTimeData(
        $trip,
        $riders
    );

// $trip->start_trip_time =
//     $startTimeData['start_trip_time'];

$trip->start_trip_message =
    $startTimeData['start_trip_message'];

// $trip->total_buffer_minutes =
//     $startTimeData['total_buffer_minutes'];

// $trip->total_required_minutes =
//     $startTimeData['total_required_minutes'];    


                                return $trip;
                            }
                        );
                };


            /*
            |--------------------------------------------------------------------------
            | Prepare All Groups
            |--------------------------------------------------------------------------
            */

            $upcoming =
                $prepareTrips(
                    $upcoming
                );

            $completed =
                $prepareTrips(
                    $completed
                );

            $cancelled =
                $prepareTrips(
                    $cancelled
                );


            /*
            |--------------------------------------------------------------------------
            | Response
            |--------------------------------------------------------------------------
            */

            return response()->json([

                'status' =>
                    true,

                'message' =>
                    'Driver trips fetched successfully.',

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

            ], 200);


        } catch (\Throwable $e) {

            \Log::error(
                'Driver My Trips Error',
                [
                    'driver_id' =>
                        $request
                            ->user()
                            ->id
                        ?? null,

                    'message' =>
                        $e->getMessage(),

                    'file' =>
                        $e->getFile(),

                    'line' =>
                        $e->getLine(),
                ]
            );


            return response()->json([

                'status' =>
                    false,

                'message' =>
                    'Unable to fetch driver trips.',

            ], 500);
        }
    }

    // public function myTrip(Request $request)
    // {
    //     $user = $request->user();


    //     if ($user->role !== 'driver') {

    //         return response()->json([
    //             'status' => false,
    //             'message' => 'Driver access only.'
    //         ], 403);
    //     }


    //     $date = $request->date
    //         ?? now()->toDateString();


    //     $trip = DB::table('trips')

    //         ->where(
    //             'driver_id',
    //             $user->id
    //         )

    //         ->where(
    //             'trip_date',
    //             $date
    //         )

    //         ->whereIn(
    //             'status',
    //             [
    //                 'scheduled',
    //                 'active'
    //             ]
    //         )

    //         ->orderBy(
    //             'departure_time'
    //         )

    //         ->first();


    //     if (!$trip) {

    //         return response()->json([
    //             'status' => true,
    //             'message' => 'No trip found.',
    //             'data' => null
    //         ]);
    //     }


    //     $riders = DB::table(
    //         'trip_riders as tr'
    //     )

    //         ->join(
    //             'users as rider',
    //             'rider.id',
    //             '=',
    //             'tr.rider_id'
    //         )

    //         ->leftJoin(
    //             'rider_profiles as rp',
    //             'rp.user_id',
    //             '=',
    //             'rider.id'
    //         )

    //         ->where(
    //             'tr.trip_id',
    //             $trip->id
    //         )

    //         ->where(
    //             'tr.booking_status',
    //             'confirmed'
    //         )

    //         ->orderBy(
    //             'tr.stop_order'
    //         )

    //         ->select(
    //             'tr.id as trip_rider_id',
    //             'rider.id as rider_id',
    //             'rider.full_name',
    //             'rp.profile_photo',
    //             'tr.pickup_address',
    //             'tr.pickup_latitude',
    //             'tr.pickup_longitude',
    //             'tr.estimated_pickup_time',
    //             'tr.stop_order',
    //             'tr.ride_status'
    //         )

    //         ->get();


    //     /*
    //     |--------------------------------------------------------------------------
    //     | Edit / Cancel Permission
    //     |--------------------------------------------------------------------------
    //     |
    //     | Driver can edit or cancel only when:
    //     |
    //     | 1. Trip status = scheduled
    //     | 2. Trip departure is more than 4 hours away
    //     | 3. No active rider is allocated
    //     |
    //     */

    //     $canEdit = false;
    //     $canCancel = false;

    //     $editReason = null;
    //     $cancelReason = null;


    //     if ($trip->status !== 'scheduled') {

    //         $editReason =
    //             'Only scheduled trips can be edited.';

    //         $cancelReason =
    //             'Only scheduled trips can be cancelled.';

    //     } else {

    //         $tripDateTime =
    //             Carbon::createFromFormat(
    //                 'Y-m-d H:i:s',
    //                 $trip->trip_date
    //                 . ' '
    //                 . $trip->departure_time,
    //                 config('app.timezone')
    //             );


    //         $now =
    //             Carbon::now(
    //                 config('app.timezone')
    //             );


    //         $lockTime =
    //             $tripDateTime
    //                 ->copy()
    //                 ->subHours(4);


    //         /*
    //         * Check allocated riders.
    //         */

    //         $hasAllocatedRiders =
    //             DB::table('trip_riders')

    //             ->where(
    //                 'trip_id',
    //                 $trip->id
    //             )

    //             ->where(
    //                 'booking_status',
    //                 '!=',
    //                 'cancelled'
    //             )

    //             ->whereIn(
    //                 'allocation_status',
    //                 [
    //                     'allocated',
    //                     'finalized',
    //                 ]
    //             )

    //             ->exists();


    //         if ($hasAllocatedRiders) {

    //             $editReason =
    //                 'Trip cannot be edited because riders are already allocated.';

    //             $cancelReason =
    //                 'Trip cannot be cancelled because riders are already allocated.';

    //         } elseif (
    //             $now->greaterThanOrEqualTo(
    //                 $lockTime
    //             )
    //         ) {

    //             $editReason =
    //                 'Trip cannot be edited within 4 hours of departure.';

    //             $cancelReason =
    //                 'Trip cannot be cancelled within 4 hours of departure.';

    //         } else {

    //             $canEdit = true;
    //             $canCancel = true;
    //         }
    //     }


    //     return response()->json([
    //         'status' => true,

    //         'data' => [

    //             'trip' => $trip,

    //             /*
    //             |--------------------------------------------------------------------------
    //             | Mobile Permissions
    //             |--------------------------------------------------------------------------
    //             */

    //             'permissions' => [

    //                 'can_edit' =>
    //                     $canEdit,

    //                 'can_cancel' =>
    //                     $canCancel,

    //                 'edit_reason' =>
    //                     $editReason,

    //                 'cancel_reason' =>
    //                     $cancelReason,
    //             ],

    //             'riders' =>
    //                 $riders,

    //             'seats_filled' =>
    //                 $riders->count(),

    //             'seats_available' =>
    //                 max(
    //                     0,
    //                     $trip->available_seats
    //                     - $riders->count()
    //                 )
    //         ]
    //     ]);
    // }


    /*
    |--------------------------------------------------------------------------
    | Start Driver Trip - Complete Flow
    |--------------------------------------------------------------------------
    |
    | This function starts a scheduled driver trip and prepares the complete
    | rider pickup sequence before the trip becomes active.
    |
    | Main Flow:
    |
    | 1. Validate Trip
    |    ----------------------------------------------------------------------
    |    Request must contain:
    |
    |    trip_id
    |
    |    The trip must exist in the trips table.
    |
    |
    | 2. Driver Validation
    |    ----------------------------------------------------------------------
    |    Only a logged-in user with:
    |
    |    role = driver
    |
    |    can start the trip.
    |
    |
    | 3. Start Database Transaction
    |    ----------------------------------------------------------------------
    |    All important database changes are executed inside a transaction.
    |
    |    This prevents situations where:
    |
    |    - trip becomes active
    |    - but rider sequence / ETA calculation fails
    |
    |    If any database or route calculation fails before commit,
    |    all changes are rolled back.
    |
    |
    | 4. Lock Scheduled Trip
    |    ----------------------------------------------------------------------
    |    The system finds the trip using:
    |
    |    trip_id
    |    driver_id = logged-in driver
    |    status = scheduled
    |
    |    lockForUpdate() is used so that the same trip cannot be started
    |    simultaneously by multiple requests.
    |
    |
    | 5. Get Waiting Riders
    |    ----------------------------------------------------------------------
    |    Only riders satisfying all these conditions are considered:
    |
    |    trip_id = current trip
    |    booking_status = confirmed
    |    allocation_status = allocated OR finalized
    |    ride_status = waiting
    |
    |
    | 6. Recalculate Pickup Sequence By Road Distance
    |    ----------------------------------------------------------------------
    |    The existing stop_order is NOT blindly trusted.
    |
    |    The sequence is recalculated when the trip starts using actual
    |    road-route distance returned by DriverRouteService.
    |
    |    The algorithm works like this:
    |
    |    Driver Start Location
    |            ↓
    |    Find nearest rider pickup
    |            ↓
    |    Set stop_order = 1
    |            ↓
    |    From Rider 1 pickup, find nearest remaining rider
    |            ↓
    |    Set stop_order = 2
    |            ↓
    |    Continue until all riders receive a sequence
    |
    |    Example:
    |
    |    Driver → Rider B = 1.2 miles
    |    Driver → Rider A = 3.0 miles
    |    Driver → Rider C = 4.5 miles
    |
    |    Rider B becomes sequence 1.
    |
    |    Then distance is recalculated from Rider B:
    |
    |    Rider B → Rider C = 1.0 mile
    |    Rider B → Rider A = 2.8 miles
    |
    |    Rider C becomes sequence 2.
    |    Rider A becomes sequence 3.
    |
    |    Final pickup order:
    |
    |    Driver
    |      ↓
    |    Rider B
    |      ↓
    |    Rider C
    |      ↓
    |    Rider A
    |
    |
    | 7. Route API Optimization
    |    ----------------------------------------------------------------------
    |    While calculating the nearest rider, the route service already returns:
    |
    |    distance_miles
    |    duration_minutes
    |
    |    These values are temporarily stored with the ordered rider.
    |
    |    The same duration is later reused for ETA calculation.
    |
    |    This avoids calling Google Routes API a second time for the exact
    |    same route leg.
    |
    |    Example with 3 riders:
    |
    |    First selection  : 3 route checks
    |    Second selection : 2 route checks
    |    Third selection  : 1 route check
    |
    |    Total = 6 route API calls
    |
    |    Without reuse, ETA calculation would require another 3 calls.
    |
    |
    | 8. Save stop_order
    |    ----------------------------------------------------------------------
    |    Each selected rider receives:
    |
    |    stop_order = 1, 2, 3, ...
    |
    |    This becomes the final pickup sequence for the trip.
    |
    |
    | 9. Validate Sequence
    |    ----------------------------------------------------------------------
    |    Every waiting rider must receive a valid sequence.
    |
    |    If:
    |
    |    ordered rider count != original rider count
    |
    |    the trip is not started and the transaction is rolled back.
    |
    |
    | 10. Start Trip
    |     ---------------------------------------------------------------------
    |     After sequence calculation succeeds:
    |
    |     trips.status = active
    |     trips.started_at = current application time
    |
    |
    | 11. Calculate Rider Estimated Pickup Time
    |     ---------------------------------------------------------------------
    |     ETA starts from trip started_at.
    |
    |     The previously calculated duration for each route leg is reused.
    |
    |     Example:
    |
    |     Trip starts at 10:00
    |
    |     Driver → Rider 1 = 10 minutes
    |     Rider 1 ETA = 10:10
    |
    |     Rider 1 → Rider 2 = 8 minutes
    |     Rider 2 ETA = 10:18
    |
    |     Rider 2 → Rider 3 = 6 minutes
    |     Rider 3 ETA = 10:24
    |
    |     Each rider's:
    |
    |     estimated_pickup_time
    |
    |     is saved in trip_riders.
    |
    |     arrival_notification_sent is also reset to false so the arrival
    |     notification cron can later send the 10-minute warning.
    |
    |
    | 12. Prepare Rider Response
    |     ---------------------------------------------------------------------
    |     Riders are fetched again ordered by:
    |
    |     stop_order ASC
    |
    |     Response contains:
    |
    |     sequence
    |     trip_rider_id
    |     rider_id
    |     rider_name
    |     rider_email
    |     fare_amount
    |
    |
    | 13. Commit Transaction
    |     ---------------------------------------------------------------------
    |     Only after:
    |
    |     - sequence calculation
    |     - stop_order update
    |     - trip activation
    |     - ETA calculation
    |
    |     succeed, the transaction is committed.
    |
    |
    | 14. Send Firebase Notification
    |     ---------------------------------------------------------------------
    |     After commit, every waiting rider with an FCM token receives:
    |
    |     Title:
    |     Trip Started
    |
    |     Message:
    |     Your driver has started the trip.
    |
    |     Firebase notification is deliberately sent AFTER DB commit.
    |
    |     Therefore Firebase failure will NOT rollback or cancel the trip.
    |
    |
    | 15. Final API Response
    |     ---------------------------------------------------------------------
    |     Response format remains simple:
    |
    |     {
    |         status,
    |         message,
    |         data: {
    |             trip: {
    |                 trip_id,
    |                 trip_date,
    |                 direction,
    |                 start_time,
    |                 status
    |             },
    |             riders: [...]
    |         }
    |     }
    |
    |
    | Final Flow
    | -------------------------------------------------------------------------
    |
    | Driver clicks Start Trip
    |          ↓
    | Validate driver + trip
    |          ↓
    | Lock scheduled trip
    |          ↓
    | Get allocated waiting riders
    |          ↓
    | Calculate nearest rider from driver start
    |          ↓
    | Assign sequence 1
    |          ↓
    | Calculate nearest remaining rider
    |          ↓
    | Assign sequence 2, 3, ...
    |          ↓
    | Store stop_order
    |          ↓
    | Mark trip active
    |          ↓
    | Calculate estimated pickup time using stored route duration
    |          ↓
    | Save rider ETA
    |          ↓
    | Commit transaction
    |          ↓
    | Send "Trip Started" push notifications
    |          ↓
    | Return trip + riders ordered by pickup sequence
    |
    |--------------------------------------------------------------------------
    */

    public function startTrip(
    Request $request,
    DriverRouteService $routeService
    ) {
        try {

            /*
            |--------------------------------------------------------------------------
            | Validation
            |--------------------------------------------------------------------------
            */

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
            | Driver Check
            |--------------------------------------------------------------------------
            */

            if (
                !$user
                ||
                $user->role !== 'driver'
            ) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Driver access only.',
                ], 403);
            }


            /*
            |--------------------------------------------------------------------------
            | Start Transaction
            |--------------------------------------------------------------------------
            */

            DB::beginTransaction();


            /*
            |--------------------------------------------------------------------------
            | Get + Lock Scheduled Trip
            |--------------------------------------------------------------------------
            */

            $trip =
                DB::table('trips')

                    ->where(
                        'id',
                        $tripId
                    )

                    ->where(
                        'driver_id',
                        $user->id
                    )

                    ->where(
                        'status',
                        'scheduled'
                    )

                    ->lockForUpdate()

                    ->first();


            if (!$trip) {

                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Scheduled trip not found.',
                ], 404);
            }


            /*
            |--------------------------------------------------------------------------
            | Get Waiting Riders
            |--------------------------------------------------------------------------
            */

            $riders =
                DB::table('trip_riders')

                    ->where(
                        'trip_id',
                        $tripId
                    )

                    ->where(
                        'booking_status',
                        'confirmed'
                    )

                    ->whereIn(
                        'allocation_status',
                        [
                            'allocated',
                            'finalized',
                        ]
                    )

                    ->where(
                        'ride_status',
                        'waiting'
                    )

                    ->get();


            /*
            |--------------------------------------------------------------------------
            | Check At Least One Rider Is Allocated
            |--------------------------------------------------------------------------
            */

            if ($riders->isEmpty()) {

                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Trip cannot be started because no riders are allocated.',
                ], 422);
            }        


            /*
            |--------------------------------------------------------------------------
            | Recalculate Rider Sequence Based On Road Distance
            |--------------------------------------------------------------------------
            |
            | Driver Start
            |      ↓
            | Nearest Rider
            |      ↓
            | Nearest Remaining Rider
            |      ↓
            | Next Nearest Rider
            |
            */

            $remainingRiders =
                $riders->values();

            $orderedRiders =
                collect();


            /*
            |--------------------------------------------------------------------------
            | Start Point
            |--------------------------------------------------------------------------
            */

            $currentLat =
                (float)
                $trip->start_latitude;

            $currentLng =
                (float)
                $trip->start_longitude;


            $sequence =
                1;


            /*
            |--------------------------------------------------------------------------
            | Find Rider Pickup Sequence
            |--------------------------------------------------------------------------
            */

            while (
                $remainingRiders->isNotEmpty()
            ) {

                $nearestIndex =
                    null;

                $nearestDistance =
                    null;

                $nearestDuration =
                    null;


                /*
                |--------------------------------------------------------------------------
                | Find Nearest Rider From Current Point
                |--------------------------------------------------------------------------
                */

                foreach (
                    $remainingRiders
                    as $index => $rider
                ) {

                    if (
                        $rider->pickup_latitude === null
                        ||
                        $rider->pickup_longitude === null
                    ) {

                        continue;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Google Route
                    |--------------------------------------------------------------------------
                    */

                    $route =
                        $routeService->calculate(

                            $currentLat,

                            $currentLng,

                            (float)
                            $rider->pickup_latitude,

                            (float)
                            $rider->pickup_longitude
                        );


                    if (
                        empty($route['status'])
                    ) {

                        Log::warning(
                            'Unable to calculate rider sequence distance.',
                            [
                                'trip_id' =>
                                    $tripId,

                                'trip_rider_id' =>
                                    $rider->id,

                                'message' =>
                                    $route['message']
                                    ?? null,
                            ]
                        );

                        continue;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Distance
                    |--------------------------------------------------------------------------
                    */

                    $distance =
                        (float) (
                            $route[
                                'distance_miles'
                            ]
                            ?? PHP_FLOAT_MAX
                        );


                    /*
                    |--------------------------------------------------------------------------
                    | Duration
                    |--------------------------------------------------------------------------
                    */

                    $duration =
                        (int) (
                            $route[
                                'duration_minutes'
                            ]
                            ?? 0
                        );


                    /*
                    |--------------------------------------------------------------------------
                    | Select Nearest Rider
                    |--------------------------------------------------------------------------
                    */

                    if (
                        $nearestDistance === null
                        ||
                        $distance < $nearestDistance
                    ) {

                        $nearestDistance =
                            $distance;

                        $nearestDuration =
                            $duration;

                        $nearestIndex =
                            $index;
                    }
                }


                /*
                |--------------------------------------------------------------------------
                | Unable To Find Valid Rider
                |--------------------------------------------------------------------------
                */

                if (
                    $nearestIndex === null
                ) {

                    break;
                }


                $nearestRider =
                    $remainingRiders[
                        $nearestIndex
                    ];


                /*
                |--------------------------------------------------------------------------
                | Validate Duration
                |--------------------------------------------------------------------------
                */

                if (
                    $nearestDuration === null
                    ||
                    $nearestDuration <= 0
                ) {

                    DB::rollBack();


                    return response()->json([
                        'status' => false,

                        'message' =>
                            'Unable to calculate rider pickup duration.',

                        'trip_rider_id' =>
                            $nearestRider->id,

                    ], 422);
                }


                /*
                |--------------------------------------------------------------------------
                | Save Sequence
                |--------------------------------------------------------------------------
                */

                DB::table(
                    'trip_riders'
                )

                ->where(
                    'id',
                    $nearestRider->id
                )

                ->update([

                    'stop_order' =>
                        $sequence,

                    'updated_at' =>
                        now(),
                ]);


                /*
                |--------------------------------------------------------------------------
                | Store Route Result Temporarily
                |--------------------------------------------------------------------------
                |
                | We reuse these values for ETA.
                |
                | No second Google API request required.
                |
                */

                $nearestRider->stop_order =
                    $sequence;

                $nearestRider->sequence_distance_miles =
                    round(
                        $nearestDistance,
                        2
                    );

                $nearestRider->sequence_duration_minutes =
                    $nearestDuration;


                /*
                |--------------------------------------------------------------------------
                | Add Rider In Final Order
                |--------------------------------------------------------------------------
                */

                $orderedRiders
                    ->push(
                        $nearestRider
                    );


                /*
                |--------------------------------------------------------------------------
                | Next Search Starts From This Rider
                |--------------------------------------------------------------------------
                */

                $currentLat =
                    (float)
                    $nearestRider
                        ->pickup_latitude;

                $currentLng =
                    (float)
                    $nearestRider
                        ->pickup_longitude;


                /*
                |--------------------------------------------------------------------------
                | Remove Selected Rider From Remaining List
                |--------------------------------------------------------------------------
                */

                $remainingRiders
                    ->forget(
                        $nearestIndex
                    );


                $remainingRiders =
                    $remainingRiders
                        ->values();


                $sequence++;
            }


            /*
            |--------------------------------------------------------------------------
            | Make Sure Every Rider Got Sequence
            |--------------------------------------------------------------------------
            */

            if (
                $orderedRiders->count()
                !==
                $riders->count()
            ) {

                DB::rollBack();


                return response()->json([
                    'status' => false,

                    'message' =>
                        'Unable to calculate pickup sequence for all riders.',

                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Start Trip
            |--------------------------------------------------------------------------
            */

            $startedAt =
                Carbon::now(
                    config('app.timezone')
                );


            $updated =
                DB::table('trips')

                    ->where(
                        'id',
                        $tripId
                    )

                    ->where(
                        'driver_id',
                        $user->id
                    )

                    ->where(
                        'status',
                        'scheduled'
                    )

                    ->update([

                        'status' =>
                            'active',

                        'started_at' =>
                            $startedAt,

                        'updated_at' =>
                            now(),
                    ]);


            if (!$updated) {

                DB::rollBack();


                return response()->json([
                    'status' => false,

                    'message' =>
                        'Unable to start trip.',

                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Calculate Estimated Pickup Times
            |--------------------------------------------------------------------------
            |
            | IMPORTANT:
            |
            | No Google Route API call here.
            |
            | sequence_duration_minutes calculated earlier
            | is reused.
            |
            */

            $estimatedTime =
                $startedAt->copy();


            foreach (
                $orderedRiders
                as $rider
            ) {

                $durationMinutes =
                    (int) (
                        $rider
                            ->sequence_duration_minutes
                        ?? 0
                    );


                if (
                    $durationMinutes <= 0
                ) {

                    DB::rollBack();


                    return response()->json([
                        'status' => false,

                        'message' =>
                            'Invalid rider pickup duration.',

                        'trip_rider_id' =>
                            $rider->id,

                    ], 422);
                }


                /*
                |--------------------------------------------------------------------------
                | Add Duration To ETA
                |--------------------------------------------------------------------------
                */

                $estimatedTime =
                    $estimatedTime
                        ->copy()
                        ->addMinutes(
                            $durationMinutes
                        );


                /*
                |--------------------------------------------------------------------------
                | Update Estimated Pickup Time
                |--------------------------------------------------------------------------
                */

                DB::table(
                    'trip_riders'
                )

                ->where(
                    'id',
                    $rider->id
                )

                ->update([

                    'estimated_pickup_time' =>
                        $estimatedTime
                            ->format(
                                'Y-m-d H:i:s'
                            ),

                    'arrival_notification_sent' =>
                        false,

                    'updated_at' =>
                        now(),
                ]);
            }


            /*
            |--------------------------------------------------------------------------
            | Get Rider Data For Response
            |--------------------------------------------------------------------------
            |
            | Return only required rider details.
            |
            */

            $tripRiders =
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
                        'tr.stop_order',
                        'asc'
                    )

                    ->select(

                        /*
                        |--------------------------------------------------------------------------
                        | Sequence
                        |--------------------------------------------------------------------------
                        */

                        'tr.stop_order as sequence',

                        /*
                        |--------------------------------------------------------------------------
                        | IDs
                        |--------------------------------------------------------------------------
                        */

                        'tr.id as trip_rider_id',

                        'tr.rider_id',

                        /*
                        |--------------------------------------------------------------------------
                        | Rider
                        |--------------------------------------------------------------------------
                        */

                        'rider.full_name as rider_name',

                        'rider.email as rider_email',

                        /*
                        |--------------------------------------------------------------------------
                        | Fare
                        |--------------------------------------------------------------------------
                        */

                        'tr.fare_amount'
                    )

                    ->get();


            /*
            |--------------------------------------------------------------------------
            | Commit
            |--------------------------------------------------------------------------
            */

            DB::commit();


            /*
            |--------------------------------------------------------------------------
            | Send Trip Started Notification
            |--------------------------------------------------------------------------
            |
            | Notification after commit.
            |
            | Firebase error does not rollback trip.
            |
            */

            try {

                $notificationRiders =
                    DB::table(
                        'trip_riders as tr'
                    )

                        ->join(
                            'users as u',
                            'u.id',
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

                        ->where(
                            'tr.ride_status',
                            'waiting'
                        )

                        ->whereNotNull(
                            'u.fcm_token'
                        )

                        ->select(
                            'u.id as rider_id',
                            'u.fcm_token',
                            'u.device_type'
                        )

                        ->get();


                $firebase =
                    new FirebaseNotificationController();


                foreach (
                    $notificationRiders
                    as $notificationRider
                ) {

                    try {

                        $result =
                            $firebase
                                ->sendSingleNotification(

                                    'Trip Started',

                                    'Your driver has started the trip.',

                                    '',

                                    $notificationRider
                                        ->device_type
                                        ?? 'android',

                                    'trip_detail',

                                    (string)
                                    $tripId,

                                    $notificationRider
                                        ->fcm_token
                                );


                        if (
                            $result !== true
                        ) {

                            Log::warning(
                                'Trip started notification failed.',
                                [
                                    'trip_id' =>
                                        $tripId,

                                    'rider_id' =>
                                        $notificationRider
                                            ->rider_id,

                                    'result' =>
                                        $result,
                                ]
                            );
                        }


                    } catch (\Throwable $e) {

                        Log::error(
                            'Trip started rider notification error.',
                            [
                                'trip_id' =>
                                    $tripId,

                                'rider_id' =>
                                    $notificationRider
                                        ->rider_id
                                    ?? null,

                                'message' =>
                                    $e->getMessage(),
                            ]
                        );
                    }
                }


            } catch (\Throwable $e) {

                Log::error(
                    'Trip started notification process failed.',
                    [
                        'trip_id' =>
                            $tripId,

                        'message' =>
                            $e->getMessage(),
                    ]
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Success Response
            |--------------------------------------------------------------------------
            |
            | SAME response structure requested.
            |
            */

            return response()->json([

                'status' =>
                    true,

                'message' =>
                    'Trip started successfully.',

                'data' => [

                    /*
                    |--------------------------------------------------------------------------
                    | Trip
                    |--------------------------------------------------------------------------
                    */

                    'trip' => [

                        'trip_id' =>
                            (int)
                            $tripId,

                        'trip_date' =>
                            $trip->trip_date,

                        'direction' =>
                            $trip->direction,

                        'start_time' =>
                            $trip->departure_time,

                        'status' =>
                            'active',
                    ],


                    /*
                    |--------------------------------------------------------------------------
                    | Riders
                    |--------------------------------------------------------------------------
                    */

                    'riders' =>
                        $tripRiders,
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

                'status' =>
                    false,

                'message' =>
                    'Validation failed.',

                'errors' =>
                    $e->errors(),

            ], 422);


        } catch (\Throwable $e) {

            if (
                DB::transactionLevel() > 0
            ) {

                DB::rollBack();
            }


            Log::error(
                'Start trip failed.',
                [
                    'trip_id' =>
                        $tripId
                        ?? null,

                    'driver_id' =>
                        $user->id
                        ?? null,

                    'message' =>
                        $e->getMessage(),

                    'file' =>
                        $e->getFile(),

                    'line' =>
                        $e->getLine(),
                ]
            );


            return response()->json([

                'status' =>
                    false,

                'message' =>
                    'Unable to start trip.',

                /*
                * Testing time par uncomment kar sakte ho:
                *
                * 'error' => $e->getMessage(),
                */

            ], 500);
        }
    }

    public function pickupRider(Request $request)
    {
        $request->validate([

            'trip_id' => [
                'required',
                'integer',
                'exists:trips,id'
            ],

            'trip_rider_id' => [
                'required',
                'integer',
                'exists:trip_riders,id'
            ],
        ]);


        $user =
            $request->user();

        $tripId =
            (int) $request->trip_id;

        $tripRiderId =
            (int) $request->trip_rider_id;


        $trip = DB::table('trips')

            ->where(
                'id',
                $tripId
            )

            ->where(
                'driver_id',
                $user->id
            )

            ->where(
                'status',
                'active'
            )

            ->first();


        if (!$trip) {

            return response()->json([
                'status' => false,
                'message' =>
                    'Active trip not found.'
            ], 404);
        }


        $updated = DB::table('trip_riders')

            ->where(
                'id',
                $tripRiderId
            )

            ->where(
                'trip_id',
                $tripId
            )

            ->where(
                'booking_status',
                'confirmed'
            )

            ->where(
                'ride_status',
                'waiting'
            )

            ->update([

                'ride_status' =>
                    'picked_up',

                'picked_up_at' =>
                    now(),

                'updated_at' =>
                    now(),
            ]);


        if (!$updated) {

            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to pickup rider.'
            ], 422);
        }


        return response()->json([
            'status' => true,
            'message' =>
                'Rider picked up successfully.'
        ]);
    }

    public function dropoffRider(Request $request)
    {
        $request->validate([

            'trip_id' => [
                'required',
                'integer',
                'exists:trips,id'
            ],

            'trip_rider_id' => [
                'required',
                'integer',
                'exists:trip_riders,id'
            ],
        ]);


        $user =
            $request->user();

        $tripId =
            (int) $request->trip_id;

        $tripRiderId =
            (int) $request->trip_rider_id;


        $trip = DB::table('trips')

            ->where(
                'id',
                $tripId
            )

            ->where(
                'driver_id',
                $user->id
            )

            ->where(
                'status',
                'active'
            )

            ->first();


        if (!$trip) {

            return response()->json([
                'status' => false,
                'message' =>
                    'Active trip not found.'
            ], 404);
        }


        $updated = DB::table('trip_riders')

            ->where(
                'id',
                $tripRiderId
            )

            ->where(
                'trip_id',
                $tripId
            )

            ->where(
                'ride_status',
                'picked_up'
            )

            ->update([

                'ride_status' =>
                    'dropped_off',

                'dropped_off_at' =>
                    now(),

                'updated_at' =>
                    now(),
            ]);


        if (!$updated) {

            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to drop off rider.'
            ], 422);
        }


        return response()->json([
            'status' => true,
            'message' =>
                'Rider dropped off successfully.'
        ]);
    }

    public function completeTrip(Request $request)
    {
        $request->validate([

            'trip_id' => [
                'required',
                'integer',
                'exists:trips,id'
            ],
        ]);


        $user =
            $request->user();

        $tripId =
            (int) $request->trip_id;


        DB::beginTransaction();


        try {

            $trip =
                DB::table('trips')

                    ->where(
                        'id',
                        $tripId
                    )

                    ->where(
                        'driver_id',
                        $user->id
                    )

                    ->where(
                        'status',
                        'active'
                    )

                    ->lockForUpdate()

                    ->first();


            if (!$trip) {

                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Active trip not found.'
                ], 404);
            }


            /*
            |--------------------------------------------------------------------------
            | Check Any Rider Still Picked Up
            |--------------------------------------------------------------------------
            */

            $pendingDropoff =
                DB::table(
                    'trip_riders'
                )

                    ->where(
                        'trip_id',
                        $tripId
                    )

                    ->where(
                        'booking_status',
                        'confirmed'
                    )

                    ->where(
                        'ride_status',
                        'picked_up'
                    )

                    ->exists();


            if ($pendingDropoff) {

                DB::rollBack();

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Please drop off all picked up riders before completing the trip.'
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Complete Trip
            |--------------------------------------------------------------------------
            */

            DB::table('trips')

                ->where(
                    'id',
                    $tripId
                )

                ->update([

                    'status' =>
                        'completed',

                    'completed_at' =>
                        now(),

                    'updated_at' =>
                        now(),
                ]);


            /*
            |--------------------------------------------------------------------------
            | Complete Rider Bookings
            |--------------------------------------------------------------------------
            */

            DB::table('trip_riders')

                ->where(
                    'trip_id',
                    $tripId
                )

                ->where(
                    'booking_status',
                    'confirmed'
                )

                ->update([

                    'booking_status' =>
                        'completed',

                    'updated_at' =>
                        now(),
                ]);


            DB::commit();


            /*
            |--------------------------------------------------------------------------
            | Get Riders
            |--------------------------------------------------------------------------
            |
            | SAME query will be used for:
            |
            | 1. Notification
            | 2. API response
            |
            | No extra rider query required.
            |
            */

            $riders =
                DB::table('trip_riders as tr')

                    ->join(
                        'users as u',
                        'u.id',
                        '=',
                        'tr.rider_id'
                    )

                    ->where(
                        'tr.trip_id',
                        $tripId
                    )

                    ->where(
                        'tr.booking_status',
                        'completed'
                    )

                    ->orderBy(
                        'tr.stop_order',
                        'asc'
                    )

                    ->select(

                        'tr.stop_order as sequence',

                        'tr.id as trip_rider_id',

                        'tr.rider_id',

                        'u.full_name as rider_name',

                        'u.email as rider_email',

                        'tr.fare_amount',

                        'u.fcm_token',

                        'u.device_type'
                    )

                    ->get();


            /*
            |--------------------------------------------------------------------------
            | Trip Completed Notifications
            |--------------------------------------------------------------------------
            */

            $firebase =
                new FirebaseNotificationController();


            /*
            |--------------------------------------------------------------------------
            | Notify Driver
            |--------------------------------------------------------------------------
            */

            if (!empty($user->fcm_token)) {

                try {

                    $firebase->sendSingleNotification(
                        'Trip Completed',
                        'Your trip has been completed successfully.',
                        '',
                        $user->device_type ?? 'android',
                        'trip_detail',
                        (string) $tripId,
                        $user->fcm_token
                    );

                } catch (\Throwable $e) {

                    \Log::error(
                        'Driver trip completion notification failed.',
                        [
                            'trip_id' =>
                                $tripId,

                            'driver_id' =>
                                $user->id,

                            'message' =>
                                $e->getMessage(),
                        ]
                    );
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Notify Riders
            |--------------------------------------------------------------------------
            */

            foreach ($riders as $rider) {

                if (empty($rider->fcm_token)) {

                    continue;
                }


                try {

                    $firebase->sendSingleNotification(
                        'Trip Completed',
                        'Your trip has been completed successfully. Thank you for riding with RIDUDE.',
                        '',
                        $rider->device_type ?? 'android',
                        'trip_detail',
                        (string) $tripId,
                        $rider->fcm_token
                    );

                } catch (\Throwable $e) {

                    \Log::error(
                        'Rider trip completion notification failed.',
                        [
                            'trip_id' =>
                                $tripId,

                            'rider_id' =>
                                $rider->rider_id,

                            'message' =>
                                $e->getMessage(),
                        ]
                    );
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Prepare Riders For Response
            |--------------------------------------------------------------------------
            |
            | Remove notification-only fields.
            | Collection map does NOT execute another DB query.
            |
            */

            $tripRiders =
                $riders
                    ->map(function ($rider) {

                        return [

                            'sequence' =>
                                (int) $rider->sequence,

                            'trip_rider_id' =>
                                (int) $rider->trip_rider_id,

                            'rider_id' =>
                                (int) $rider->rider_id,

                            'rider_name' =>
                                $rider->rider_name,

                            'rider_email' =>
                                $rider->rider_email,

                            'fare_amount' =>
                                $rider->fare_amount,
                        ];
                    })
                    ->values();


            /*
            |--------------------------------------------------------------------------
            | Success Response
            |--------------------------------------------------------------------------
            */

            return response()->json([

                'status' =>
                    true,

                'message' =>
                    'Trip completed successfully.',

                'data' => [

                    'trip' => [

                        'trip_id' =>
                            (int) $tripId,

                        'trip_date' =>
                            $trip->trip_date,

                        'direction' =>
                            $trip->direction,

                        'start_time' =>
                            $trip->departure_time,

                        'status' =>
                            'completed',
                    ],

                    'riders' =>
                        $tripRiders,
                ],

            ], 200);


        } catch (Throwable $e) {

            if (
                DB::transactionLevel() > 0
            ) {

                DB::rollBack();
            }


            \Log::error(
                'Complete Trip Error',
                [
                    'trip_id' =>
                        $tripId,

                    'driver_id' =>
                        $user->id,

                    'error' =>
                        $e->getMessage(),
                ]
            );


            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to complete trip.'
            ], 500);
        }
    }

    public function earnings(Request $request)
    {
        try {

            $user = $request->user();


            /*
            |--------------------------------------------------------------------------
            | Period
            |--------------------------------------------------------------------------
            |
            | this_week
            | last_week
            | this_month
            | all
            |
            */

            $period =
                $request->get(
                    'period',
                    'this_week'
                );


            /*
            |--------------------------------------------------------------------------
            | Date Range
            |--------------------------------------------------------------------------
            */

            switch ($period) {

                case 'last_week':

                    $startDate =
                        Carbon::now()
                            ->subWeek()
                            ->startOfWeek(
                                Carbon::MONDAY
                            );

                    $endDate =
                        Carbon::now()
                            ->subWeek()
                            ->endOfWeek(
                                Carbon::SUNDAY
                            );

                    break;


                case 'this_month':

                    $startDate =
                        Carbon::now()
                            ->startOfMonth();

                    $endDate =
                        Carbon::now()
                            ->endOfMonth();

                    break;


                case 'all':

                    $startDate = null;
                    $endDate = null;

                    break;


                case 'this_week':

                default:

                    $period =
                        'this_week';

                    $startDate =
                        Carbon::now()
                            ->startOfWeek(
                                Carbon::MONDAY
                            );

                    $endDate =
                        Carbon::now()
                            ->endOfWeek(
                                Carbon::SUNDAY
                            );

                    break;
            }


            /*
            |--------------------------------------------------------------------------
            | Completed Trips Query
            |--------------------------------------------------------------------------
            */

            $completedTripsQuery =
                DB::table(
                    'trips'
                )

                ->where(
                    'driver_id',
                    $user->id
                )

                ->where(
                    'status',
                    'completed'
                );


            if (
                $startDate
                &&
                $endDate
            ) {

                $completedTripsQuery

                    ->whereDate(
                        'trip_date',
                        '>=',
                        $startDate
                            ->toDateString()
                    )

                    ->whereDate(
                        'trip_date',
                        '<=',
                        $endDate
                            ->toDateString()
                    );
            }


            /*
            |--------------------------------------------------------------------------
            | Trips Completed
            |--------------------------------------------------------------------------
            */

            $tripsCompleted =
                (clone $completedTripsQuery)
                    ->count();


            /*
            |--------------------------------------------------------------------------
            | Riders Carried
            |--------------------------------------------------------------------------
            */

            $ridersQuery =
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
                    't.driver_id',
                    $user->id
                )

                ->where(
                    't.status',
                    'completed'
                )

                ->where(
                    'tr.ride_status',
                    'dropped_off'
                )

                ->where(
                    'tr.booking_status',
                    'confirmed'
                );


            if (
                $startDate
                &&
                $endDate
            ) {

                $ridersQuery

                    ->whereDate(
                        't.trip_date',
                        '>=',
                        $startDate
                            ->toDateString()
                    )

                    ->whereDate(
                        't.trip_date',
                        '<=',
                        $endDate
                            ->toDateString()
                    );
            }


            $ridersCarried =
                (clone $ridersQuery)
                    ->count();


            /*
            |--------------------------------------------------------------------------
            | Total Earnings
            |--------------------------------------------------------------------------
            */

            $totalEarnings =
                (float)
                (
                    (clone $ridersQuery)
                        ->sum(
                            'tr.fare_amount'
                        )
                    ?? 0
                );


            /*
            |--------------------------------------------------------------------------
            | Hours Online
            |--------------------------------------------------------------------------
            |
            | For now:
            | Trip started_at -> completed_at
            |
            */

            $completedTrips =
                (clone $completedTripsQuery)
                    ->select(
                        'id',
                        'started_at',
                        'completed_at'
                    )
                    ->get();


            $totalMinutes = 0;


            foreach (
                $completedTrips as $trip
            ) {

                if (
                    $trip->started_at
                    &&
                    $trip->completed_at
                ) {

                    $startedAt =
                        Carbon::parse(
                            $trip->started_at
                        );

                    $completedAt =
                        Carbon::parse(
                            $trip->completed_at
                        );


                    $totalMinutes +=
                        $startedAt
                            ->diffInMinutes(
                                $completedAt
                            );
                }
            }


            $hoursOnline =
                round(
                    $totalMinutes / 60,
                    1
                );


            /*
            |--------------------------------------------------------------------------
            | Daily Earnings Overview
            |--------------------------------------------------------------------------
            */

            $earningsOverview = [];


            if (
                $period !== 'all'
            ) {

                $days =
                    CarbonPeriod::create(
                        $startDate,
                        $endDate
                    );


                foreach (
                    $days as $day
                ) {

                    $dayEarning =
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
                            't.driver_id',
                            $user->id
                        )

                        ->where(
                            't.status',
                            'completed'
                        )

                        ->where(
                            'tr.ride_status',
                            'dropped_off'
                        )

                        ->where(
                            'tr.booking_status',
                            'confirmed'
                        )

                        ->whereDate(
                            't.trip_date',
                            $day
                                ->toDateString()
                        )

                        ->sum(
                            'tr.fare_amount'
                        );


                    $earningsOverview[] = [

                        'date' =>
                            $day
                                ->toDateString(),

                        'day' =>
                            $day
                                ->format('D'),

                        'amount' =>
                            round(
                                (float)
                                $dayEarning,
                                2
                            ),
                    ];
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Recent Trips
            |--------------------------------------------------------------------------
            */

            $recentTripsQuery =
                DB::table(
                    'trips as t'
                )

                ->where(
                    't.driver_id',
                    $user->id
                )

                ->where(
                    't.status',
                    'completed'
                );


            if (
                $startDate
                &&
                $endDate
            ) {

                $recentTripsQuery

                    ->whereDate(
                        't.trip_date',
                        '>=',
                        $startDate
                            ->toDateString()
                    )

                    ->whereDate(
                        't.trip_date',
                        '<=',
                        $endDate
                            ->toDateString()
                    );
            }


            $recentTrips =
                $recentTripsQuery

                    ->orderByDesc(
                        't.trip_date'
                    )

                    ->orderByDesc(
                        't.departure_time'
                    )

                    ->limit(5)

                    ->select(
                        't.id',
                        't.trip_date',
                        't.departure_time',
                        't.direction',
                        't.start_name',
                        't.start_address',
                        't.destination_name',
                        't.destination_address',
                        't.started_at',
                        't.completed_at'
                    )

                    ->get();


            /*
            |--------------------------------------------------------------------------
            | Attach Riders + Earnings To Each Trip
            |--------------------------------------------------------------------------
            */

            foreach (
                $recentTrips as $trip
            ) {

                $trip->riders_count =
                    DB::table(
                        'trip_riders'
                    )

                    ->where(
                        'trip_id',
                        $trip->id
                    )

                    ->where(
                        'ride_status',
                        'dropped_off'
                    )

                    ->where(
                        'booking_status',
                        'confirmed'
                    )

                    ->count();


                $trip->earnings =
                    round(
                        (float)
                        DB::table(
                            'trip_riders'
                        )

                        ->where(
                            'trip_id',
                            $trip->id
                        )

                        ->where(
                            'ride_status',
                            'dropped_off'
                        )

                        ->where(
                            'booking_status',
                            'confirmed'
                        )

                        ->sum(
                            'fare_amount'
                        ),
                        2
                    );
            }


            /*
            |--------------------------------------------------------------------------
            | Previous Week Comparison
            |--------------------------------------------------------------------------
            */

            $comparisonPercentage = null;


            if (
                $period ===
                'this_week'
            ) {

                $previousStart =
                    Carbon::now()
                        ->subWeek()
                        ->startOfWeek(
                            Carbon::MONDAY
                        );


                $previousEnd =
                    Carbon::now()
                        ->subWeek()
                        ->endOfWeek(
                            Carbon::SUNDAY
                        );


                $previousEarnings =
                    (float)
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
                        't.driver_id',
                        $user->id
                    )

                    ->where(
                        't.status',
                        'completed'
                    )

                    ->where(
                        'tr.ride_status',
                        'dropped_off'
                    )

                    ->where(
                        'tr.booking_status',
                        'confirmed'
                    )

                    ->whereBetween(
                        't.trip_date',
                        [
                            $previousStart
                                ->toDateString(),

                            $previousEnd
                                ->toDateString(),
                        ]
                    )

                    ->sum(
                        'tr.fare_amount'
                    );


                if (
                    $previousEarnings > 0
                ) {

                    $comparisonPercentage =
                        round(
                            (
                                (
                                    $totalEarnings
                                    -
                                    $previousEarnings
                                )
                                /
                                $previousEarnings
                            )
                            *
                            100,
                            2
                        );

                } elseif (
                    $totalEarnings > 0
                ) {

                    $comparisonPercentage =
                        100;
                } else {

                    $comparisonPercentage =
                        0;
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Driver Rating
            |--------------------------------------------------------------------------
            |
            | Rating table structure has not yet been provided.
            | Keep null until ratings module is connected.
            |
            */

            $driverRating =
                null;


            /*
            |--------------------------------------------------------------------------
            | Response
            |--------------------------------------------------------------------------
            */

            return response()->json([

                'status' =>
                    true,

                'data' => [

                    'period' =>
                        $period,

                    'date_range' => [

                        'from' =>
                            $startDate
                                ? $startDate
                                    ->toDateString()
                                : null,

                        'to' =>
                            $endDate
                                ? $endDate
                                    ->toDateString()
                                : null,
                    ],


                    /*
                    * Main Card
                    */
                    'total_earnings' =>
                        round(
                            $totalEarnings,
                            2
                        ),

                    'currency' =>
                        'USD',

                    'comparison_percentage' =>
                        $comparisonPercentage,


                    /*
                    * Statistics
                    */
                    'stats' => [

                        'trips_completed' =>
                            $tripsCompleted,

                        'riders_carried' =>
                            $ridersCarried,

                        'hours_online' =>
                            $hoursOnline,

                        'driver_rating' =>
                            $driverRating,
                    ],


                    /*
                    * Graph
                    */
                    'earnings_overview' =>
                        $earningsOverview,


                    /*
                    * Recent Trips
                    */
                    'recent_trips' =>
                        $recentTrips,
                ]

            ]);


        } catch (\Throwable $e) {

            return response()->json([

                'status' =>
                    false,

                'message' =>
                    'Unable to load earnings.',

                'error' =>
                    $e->getMessage(),

            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Get Driver Profile
    |--------------------------------------------------------------------------
    */

    public function showProfile(Request $request)
    {
        try {

            $user = $request->user();


            $profile =
                DB::table('users as u')

                ->leftJoin(
                    'driver_profiles as dp',
                    'dp.user_id',
                    '=',
                    'u.id'
                )

                ->leftJoin(
                    'driver_vehicles as dv',
                    'dv.user_id',
                    '=',
                    'u.id'
                )

                ->where(
                    'u.id',
                    $user->id
                )

                ->select(

                    /*
                     * User
                     */
                    'u.id',
                    'u.full_name',
                    'u.email',
                    'u.country_code',
                    'u.phone_number',
                    'u.role',

                    /*
                     * Driver Profile
                     */
                    'dp.date_of_birth',
                    'dp.gender',
                    'dp.address',
                    'dp.city',
                    'dp.state',
                    'dp.zip_code',
                    'dp.profile_photo',

                    /*
                     * Vehicle
                     */
                    'dv.car_make',
                    'dv.car_model',
                    'dv.car_year',
                    'dv.car_color',
                    'dv.license_plate_number',
                    'dv.front_photo',
                    'dv.back_photo'
                )

                ->first();


            if (!$profile) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Driver profile not found.',
                ], 404);
            }


            /*
            |--------------------------------------------------------------------------
            | Payment Methods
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
                    $user->id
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


            return response()->json([
                'status' => true,

                'data' => [

                    'profile' =>
                        $profile,

                    'payment_methods' =>
                        $paymentMethods,
                ]
            ]);


        } catch (Throwable $e) {

            return response()->json([
                'status' => false,
                'message' =>
                    'Unable to load driver profile.',
                'error' =>
                    $e->getMessage(),
            ], 500);
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Update Driver Profile
    |--------------------------------------------------------------------------
    */

    public function updateProfile(Request $request)
    {
        try {

            $user = $request->user();


            $request->validate([

                'full_name' => [
                    'nullable',
                    'string',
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

                'date_of_birth' => [
                    'nullable',
                    'date',
                ],

                'gender' => [
                    'nullable',
                    'string',
                    'max:50',
                ],

                'address' => [
                    'nullable',
                    'string',
                    'max:500',
                ],

                'city' => [
                    'nullable',
                    'string',
                    'max:255',
                ],

                'state' => [
                    'nullable',
                    'string',
                    'max:255',
                ],

                'zip_code' => [
                    'nullable',
                    'string',
                    'max:20',
                ],

                'profile_photo' => [
                    'nullable',
                    'image',
                    'max:5120',
                ],

                'car_make' => [
                    'nullable',
                    'string',
                    'max:255',
                ],

                'car_model' => [
                    'nullable',
                    'string',
                    'max:255',
                ],

                'car_year' => [
                    'nullable',
                    'integer',
                ],

                'car_color' => [
                    'nullable',
                    'string',
                    'max:100',
                ],

                'license_plate_number' => [
                    'nullable',
                    'string',
                    'max:100',
                ],

                'front_photo' => [
                    'nullable',
                    'image',
                    'max:5120',
                ],

                'back_photo' => [
                    'nullable',
                    'image',
                    'max:5120',
                ],

                'payment_method_ids' => [
                    'nullable',
                    'array',
                ],

                'payment_method_ids.*' => [
                    'integer',
                    'exists:payment_methods,id',
                ],
            ]);


            /*
            |--------------------------------------------------------------------------
            | Duplicate Phone Check
            |--------------------------------------------------------------------------
            */

            $countryCode =
                $request->country_code
                ?? $user->country_code;


            $phoneNumber =
                $request->phone_number
                ?? $user->phone_number;


            if (
                $countryCode
                &&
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
            | Update User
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
            | Driver Profile
            |--------------------------------------------------------------------------
            */

            $profile =
                DB::table(
                    'driver_profiles'
                )

                ->where(
                    'user_id',
                    $user->id
                )

                ->first();


            $profileData = [];


            if (
                $request->has(
                    'date_of_birth'
                )
            ) {

                $profileData[
                    'date_of_birth'
                ] =
                    $request->date_of_birth;
            }


            if (
                $request->has(
                    'gender'
                )
            ) {

                $profileData[
                    'gender'
                ] =
                    $request->gender;
            }


            if (
                $request->has(
                    'address'
                )
            ) {

                $profileData[
                    'address'
                ] =
                    $request->address;
            }


            if (
                $request->has(
                    'city'
                )
            ) {

                $profileData[
                    'city'
                ] =
                    $request->city;
            }


            if (
                $request->has(
                    'state'
                )
            ) {

                $profileData[
                    'state'
                ] =
                    $request->state;
            }


            if (
                $request->has(
                    'zip_code'
                )
            ) {

                $profileData[
                    'zip_code'
                ] =
                    $request->zip_code;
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

                $profilePhoto =
                    $request
                        ->file(
                            'profile_photo'
                        )
                        ->store(
                            'drivers/profile',
                            'public'
                        );


                $profileData[
                    'profile_photo'
                ] =
                    $profilePhoto;
            }


            if (
                !empty(
                    $profileData
                )
            ) {

                $profileData[
                    'updated_at'
                ] =
                    now();


                if ($profile) {

                    DB::table(
                        'driver_profiles'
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
                        'created_at'
                    ] =
                        now();


                    DB::table(
                        'driver_profiles'
                    )
                    ->insert(
                        $profileData
                    );
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Vehicle
            |--------------------------------------------------------------------------
            */

            $vehicle =
                DB::table(
                    'driver_vehicles'
                )

                ->where(
                    'user_id',
                    $user->id
                )

                ->first();


            $vehicleData = [];


            if (
                $request->has(
                    'car_make'
                )
            ) {

                $vehicleData[
                    'car_make'
                ] =
                    $request->car_make;
            }


            if (
                $request->has(
                    'car_model'
                )
            ) {

                $vehicleData[
                    'car_model'
                ] =
                    $request->car_model;
            }


            if (
                $request->has(
                    'car_year'
                )
            ) {

                $vehicleData[
                    'car_year'
                ] =
                    $request->car_year;
            }


            if (
                $request->has(
                    'car_color'
                )
            ) {

                $vehicleData[
                    'car_color'
                ] =
                    $request->car_color;
            }


            if (
                $request->has(
                    'license_plate_number'
                )
            ) {

                $vehicleData[
                    'license_plate_number'
                ] =
                    $request->license_plate_number;
            }


            /*
            |--------------------------------------------------------------------------
            | Vehicle Photos
            |--------------------------------------------------------------------------
            */

            if (
                $request->hasFile(
                    'front_photo'
                )
            ) {

                $vehicleData[
                    'front_photo'
                ] =
                    $request
                        ->file(
                            'front_photo'
                        )
                        ->store(
                            'drivers/vehicles',
                            'public'
                        );
            }


            if (
                $request->hasFile(
                    'back_photo'
                )
            ) {

                $vehicleData[
                    'back_photo'
                ] =
                    $request
                        ->file(
                            'back_photo'
                        )
                        ->store(
                            'drivers/vehicles',
                            'public'
                        );
            }


            if (
                !empty(
                    $vehicleData
                )
            ) {

                $vehicleData[
                    'updated_at'
                ] =
                    now();


                if ($vehicle) {

                    DB::table(
                        'driver_vehicles'
                    )

                    ->where(
                        'user_id',
                        $user->id
                    )

                    ->update(
                        $vehicleData
                    );

                } else {

                    $vehicleData[
                        'user_id'
                    ] =
                        $user->id;

                    $vehicleData[
                        'created_at'
                    ] =
                        now();


                    DB::table(
                        'driver_vehicles'
                    )
                    ->insert(
                        $vehicleData
                    );
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Payment Methods
            |--------------------------------------------------------------------------
            */

            if (
                $request->has(
                    'payment_method_ids'
                )
            ) {

                DB::table(
                    'driver_payment_methods'
                )

                ->where(
                    'user_id',
                    $user->id
                )

                ->delete();


                foreach (
                    $request->payment_method_ids
                    as $paymentMethodId
                ) {

                    DB::table(
                        'driver_payment_methods'
                    )

                    ->insert([

                        'user_id' =>
                            $user->id,

                        'payment_method_id' =>
                            $paymentMethodId,

                        'created_at' =>
                            now(),

                        'updated_at' =>
                            now(),
                    ]);
                }
            }


            DB::commit();


            return response()->json([
                'status' => true,
                'message' =>
                    'Driver profile updated successfully.',
            ]);


        } catch (\Illuminate\Validation\ValidationException $e) {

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
                    'Unable to update driver profile.',

                'error' =>
                    $e->getMessage(),

            ], 500);
        }
    }


    // block rider
    public function blockRider(Request $request)
    {
        try {

            $user =
                $request->user();


            /*
            |--------------------------------------------------------------------------
            | Driver Check
            |--------------------------------------------------------------------------
            */

            if (
                !$user
                ||
                $user->role !== 'driver'
            ) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Driver access only.',
                ], 403);
            }


            /*
            |--------------------------------------------------------------------------
            | Validation
            |--------------------------------------------------------------------------
            */

            $request->validate([

                'rider_id' => [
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
            | Rider Check
            |--------------------------------------------------------------------------
            */

            $rider =
                DB::table('users')

                    ->where(
                        'id',
                        $request->rider_id
                    )

                    ->where(
                        'role',
                        'rider'
                    )

                    ->first();


            if (!$rider) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Rider not found.',
                ], 404);
            }


            /*
            |--------------------------------------------------------------------------
            | Already Blocked
            |--------------------------------------------------------------------------
            */

            $alreadyBlocked =
                DB::table(
                    'driver_blocked_riders'
                )

                ->where(
                    'driver_id',
                    $user->id
                )

                ->where(
                    'rider_id',
                    $rider->id
                )

                ->exists();


            if ($alreadyBlocked) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Rider is already blocked.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Block Rider
            |--------------------------------------------------------------------------
            */

            $blockId =
                DB::table(
                    'driver_blocked_riders'
                )

                ->insertGetId([

                    'driver_id' =>
                        $user->id,

                    'rider_id' =>
                        $rider->id,

                    'reason' =>
                        $request->reason,

                    'created_at' =>
                        now(),

                    'updated_at' =>
                        now(),
                ]);


            return response()->json([

                'status' =>
                    true,

                'message' =>
                    'Rider blocked successfully.',

                'data' => [

                    'block_id' =>
                        $blockId,

                    'rider_id' =>
                        (int) $rider->id,

                    'reason' =>
                        $request->reason,
                ],

            ], 200);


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


        } catch (\Throwable $e) {

            \Log::error(
                'Block Rider Error',
                [
                    'driver_id' =>
                        $request
                            ->user()
                            ->id
                        ?? null,

                    'rider_id' =>
                        $request->rider_id
                        ?? null,

                    'message' =>
                        $e->getMessage(),
                ]
            );


            return response()->json([

                'status' =>
                    false,

                'message' =>
                    'Unable to block rider.',

            ], 500);
        }
    }


    function sendTestNotification(){
        
       // $firebaseController = new FirebaseNotificationController();
        $fcmnoti = new FirebaseNotificationController();
      //  $token = $verifySingleBus->fcm_no;
        $token = 'dB38OBSeQCizN-YvxCd7Cy:APA91bFGJYfiwLm3JPTog9oznQlQ01qDbGyB42R-2vVn6XbA0kT89T2rkO2-9FZOwHXw4pofIsEq8fIwj0Fr08xJPonNX_2hxGX4nD3VIG-wPRJQXZdBzJE';
        $imageUrl = '';
        $source = '';
        $action = '';
        $actionDestination = '';
        $title = 'test notification';
        $body = 'This is a test notification';
        $result = $fcmnoti->sendSingleNotification(
            $title, 
            $body, 
            $imageUrl, 
            $source, 
            $action, 
            $actionDestination, 
            $token
        );

        dd($result);
    }

}    
    