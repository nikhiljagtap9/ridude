<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Http\Controllers\FirebaseNotificationController;

class SendRiderArrivalNotification extends Command
{
    protected $signature =
        'ridude:send-arrival-notification';

    protected $description =
        'Send rider notification when driver is about 10 minutes away';


    public function handle(): int
    {
        try {

            $now =
                Carbon::now(
                    config('app.timezone')
                );


            /*
            |--------------------------------------------------------------------------
            | Get Riders Waiting For Pickup
            |--------------------------------------------------------------------------
            */

            $riders =
                DB::table('trip_riders as tr')

                    ->join(
                        'trips as t',
                        't.id',
                        '=',
                        'tr.trip_id'
                    )

                    ->join(
                        'users as u',
                        'u.id',
                        '=',
                        'tr.rider_id'
                    )

                    ->where(
                        't.status',
                        'active'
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
                        'tr.estimated_pickup_time'
                    )

                    ->where(
                        'tr.arrival_notification_sent',
                        0
                    )

                    ->select(
                        'tr.id as trip_rider_id',
                        'tr.trip_id',
                        'tr.rider_id',
                        'tr.estimated_pickup_time',
                        'u.fcm_token',
                        'u.device_type'
                    )

                    ->get();


            if ($riders->isEmpty()) {

                $this->info(
                    'No pending arrival notifications.'
                );

                return Command::SUCCESS;
            }


            $firebase =
                new FirebaseNotificationController();


            foreach ($riders as $rider) {

                try {

                    /*
                    |--------------------------------------------------------------------------
                    | Estimated Pickup Time
                    |--------------------------------------------------------------------------
                    */

                    $estimatedPickupTime =
                        Carbon::parse(
                            $rider->estimated_pickup_time,
                            config('app.timezone')
                        );


                    /*
                    |--------------------------------------------------------------------------
                    | Minutes Remaining
                    |--------------------------------------------------------------------------
                    */

                    $minutesRemaining =
                        $now->diffInMinutes(
                            $estimatedPickupTime,
                            false
                        );


                    /*
                    |--------------------------------------------------------------------------
                    | Only Send Between 1 And 10 Minutes
                    |--------------------------------------------------------------------------
                    */

                    if (
                        $minutesRemaining <= 0
                        ||
                        $minutesRemaining > 10
                    ) {
                        continue;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | FCM Token
                    |--------------------------------------------------------------------------
                    */

                    if (
                        empty($rider->fcm_token)
                    ) {

                        Log::warning(
                            'Arrival notification skipped. FCM token missing.',
                            [
                                'rider_id' =>
                                    $rider->rider_id,

                                'trip_rider_id' =>
                                    $rider->trip_rider_id,
                            ]
                        );

                        continue;
                    }


                    /*
                    |--------------------------------------------------------------------------
                    | Send Push Notification
                    |--------------------------------------------------------------------------
                    */

                    $result =
                        $firebase
                            ->sendSingleNotification(
                                'Driver Arriving Soon',
                                'Your driver is about 10 minutes away. Please be ready at your pickup location.',
                                '',
                                $rider->device_type
                                    ?? 'android',
                                'trip_detail',
                                (string)
                                $rider->trip_id,
                                $rider->fcm_token
                            );


                    /*
                    |--------------------------------------------------------------------------
                    | Mark Notification Sent
                    |--------------------------------------------------------------------------
                    */

                    if ($result === true) {

                        DB::table('trip_riders')

                            ->where(
                                'id',
                                $rider->trip_rider_id
                            )

                            ->update([

                                'arrival_notification_sent' =>
                                    1,

                                'updated_at' =>
                                    now(),
                            ]);


                        Log::info(
                            'Driver arriving soon notification sent.',
                            [
                                'trip_id' =>
                                    $rider->trip_id,

                                'trip_rider_id' =>
                                    $rider->trip_rider_id,

                                'rider_id' =>
                                    $rider->rider_id,

                                'estimated_pickup_time' =>
                                    $rider
                                        ->estimated_pickup_time,

                                'minutes_remaining' =>
                                    $minutesRemaining,
                            ]
                        );


                    } else {

                        Log::error(
                            'Driver arriving soon notification failed.',
                            [
                                'trip_rider_id' =>
                                    $rider->trip_rider_id,

                                'rider_id' =>
                                    $rider->rider_id,

                                'result' =>
                                    $result,
                            ]
                        );
                    }


                } catch (\Throwable $e) {

                    Log::error(
                        'Arrival notification rider error.',
                        [
                            'trip_rider_id' =>
                                $rider
                                    ->trip_rider_id
                                    ?? null,

                            'message' =>
                                $e->getMessage(),
                        ]
                    );
                }
            }


            $this->info(
                'Arrival notification cron completed.'
            );


            return Command::SUCCESS;


        } catch (\Throwable $e) {

            Log::error(
                'Arrival notification cron failed.',
                [
                    'message' =>
                        $e->getMessage(),

                    'file' =>
                        $e->getFile(),

                    'line' =>
                        $e->getLine(),
                ]
            );


            $this->error(
                $e->getMessage()
            );


            return Command::FAILURE;
        }
    }
}