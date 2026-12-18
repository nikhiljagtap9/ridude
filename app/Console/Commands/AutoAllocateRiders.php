<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\RiderAllocationService;
use Carbon\Carbon;

class AutoAllocateRiders extends Command
{
    protected $signature =
        'riders:auto-allocate';


    protected $description =
        'Allocate pending rider requests to best matching driver trips within the UTC allocation window.';


    public function handle(
        RiderAllocationService $allocationService
    ): int {

        /*
        |--------------------------------------------------------------------------
        | Current UTC Time
        |--------------------------------------------------------------------------
        |
        | All allocation time comparisons are now performed in UTC.
        |
        */

        $now = Carbon::now(config('app.timezone'));
      //  dd($now);
        //  dd([
        //         'timezone' => config('app.timezone'),
        //         'now' => Carbon::now(config('app.timezone'))->format('Y-m-d H:i:s'),
        //     ]);



        $allocationWindowEnd =
            $now
                ->copy()
                ->addHours(4);


        /*
        |--------------------------------------------------------------------------
        | Get Pending Rider Requests Inside 4 Hour UTC Window
        |--------------------------------------------------------------------------
        |
        | requested_trip_utc example:
        |
        | Rider local:
        | 2026-12-18 10:00 Asia/Kolkata
        |
        | Stored:
        | 2026-12-18 04:30:00 UTC
        |
        | Cron will process only requests whose UTC trip time is:
        |
        | now <= requested_trip_utc <= now + 4 hours
        |
        */

        $pendingRequests =
            DB::table(
                'trip_riders'
            )

            ->whereNull(
                'trip_id'
            )

            ->where(
                'allocation_status',
                'pending'
            )

            ->where(
                'booking_status',
                '!=',
                'cancelled'
            )

            ->whereNotNull(
                'requested_trip_utc'
            )

            ->whereNotNull(
                'requested_direction'
            )

            ->whereBetween(
                'requested_trip_utc',
                [
                    $now
                        ->copy()
                        ->format(
                            'Y-m-d H:i:s'
                        ),

                    $allocationWindowEnd
                        ->copy()
                        ->format(
                            'Y-m-d H:i:s'
                        ),
                ]
            )

            ->orderBy(
                'requested_trip_utc',
                'asc'
            )

            ->get();


        /*
        |--------------------------------------------------------------------------
        | No Pending Requests
        |--------------------------------------------------------------------------
        */

        if (
            $pendingRequests
                ->isEmpty()
        ) {

            $this->info(
                'No pending rider requests found inside UTC allocation window.'
            );

            Log::info(
                'No rider requests inside allocation window',
                [
                    'utc_now' =>
                        $now->format(
                            'Y-m-d H:i:s'
                        ),

                    'utc_window_end' =>
                        $allocationWindowEnd
                            ->format(
                                'Y-m-d H:i:s'
                            ),
                ]
            );

            return
                self::SUCCESS;
        }


        /*
        |--------------------------------------------------------------------------
        | Process Pending Requests
        |--------------------------------------------------------------------------
        */

        foreach (
            $pendingRequests
            as $request
        ) {

            try {

                /*
                 * allocateBestTrip() will check:
                 *
                 * 1. Matching UTC trip time
                 * 2. Same direction
                 * 3. Workplace match
                 * 4. Seat availability
                 * 5. Driver route
                 * 6. Driver trip is valid for allocation
                 */

                $result =
                    $allocationService
                        ->allocateBestTrip(
                            $request->id
                        );


                /*
                |--------------------------------------------------------------------------
                | Allocated
                |--------------------------------------------------------------------------
                */

                if (
                    !empty(
                        $result['status']
                    )
                ) {

                    $this->info(
                        'Rider allocated: '
                        . $request->id
                        . ' | trip_id: '
                        . $result['trip_id']
                    );


                    Log::info(
                        'Rider auto allocated',
                        [
                            'trip_rider_id' =>
                                $request->id,

                            'requested_trip_date' =>
                                $request
                                    ->requested_trip_date,

                            'requested_trip_utc' =>
                                $request
                                    ->requested_trip_utc,

                            'timezone' =>
                                $request
                                    ->timezone
                                ?? null,

                            'requested_direction' =>
                                $request
                                    ->requested_direction,

                            'trip_id' =>
                                $result[
                                    'trip_id'
                                ]
                                ?? null,

                            'driver_id' =>
                                $result[
                                    'driver_id'
                                ]
                                ?? null,
                        ]
                    );


                } else {

                    /*
                    |--------------------------------------------------------------------------
                    | Still Pending
                    |--------------------------------------------------------------------------
                    |
                    | Examples:
                    |
                    | - No matching driver
                    | - No seats
                    | - Route mismatch
                    | - Driver trip unavailable
                    |
                    | Cron will retry again.
                    |
                    */

                    $message =
                        $result[
                            'message'
                        ]
                        ?? 'Unable to allocate';


                    $this->warn(
                        'Pending: '
                        . $request->id
                        . ' - '
                        . $message
                    );


                    Log::info(
                        'Rider allocation still pending',
                        [
                            'trip_rider_id' =>
                                $request->id,

                            'requested_trip_date' =>
                                $request
                                    ->requested_trip_date,

                            'requested_trip_utc' =>
                                $request
                                    ->requested_trip_utc,

                            'timezone' =>
                                $request
                                    ->timezone
                                ?? null,

                            'requested_direction' =>
                                $request
                                    ->requested_direction,

                            'message' =>
                                $message,
                        ]
                    );
                }


            } catch (\Throwable $e) {

                /*
                |--------------------------------------------------------------------------
                | Error
                |--------------------------------------------------------------------------
                */

                Log::error(
                    'Rider cron allocation error',
                    [
                        'trip_rider_id' =>
                            $request->id,

                        'requested_trip_date' =>
                            $request
                                ->requested_trip_date
                                ?? null,

                        'requested_trip_utc' =>
                            $request
                                ->requested_trip_utc
                                ?? null,

                        'timezone' =>
                            $request
                                ->timezone
                                ?? null,

                        'requested_direction' =>
                            $request
                                ->requested_direction
                                ?? null,

                        'message' =>
                            $e->getMessage(),

                        'file' =>
                            $e->getFile(),

                        'line' =>
                            $e->getLine(),
                    ]
                );


                $this->error(
                    'Error: '
                    . $request->id
                    . ' - '
                    . $e->getMessage()
                );
            }
        }


        return
            self::SUCCESS;
    }
}