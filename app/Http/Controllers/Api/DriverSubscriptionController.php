<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class DriverSubscriptionController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Subscribe Driver
    |--------------------------------------------------------------------------
    |
    | Driver can select subscription only after admin approval.
    |
    | Request:
    |
    | subscription_plan_id
    | free_trial = yes / no
    |
    */

    public function subscribe(Request $request)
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
            | Driver Must Be Approved
            |--------------------------------------------------------------------------
            */

            if (
                $user->status !== 'approved'
            ) {

                return response()->json([
                    'status' => false,

                    'message' =>
                        'Your driver account must be approved before selecting a subscription plan.',

                ], 403);
            }


            /*
            |--------------------------------------------------------------------------
            | Validation
            |--------------------------------------------------------------------------
            */

            $request->validate([

                'subscription_plan_id' => [
                    'required',
                    'integer',

                    Rule::exists(
                        'subscription_plans',
                        'id'
                    )->where(function ($query) {

                        $query->where(
                            'is_active',
                            1
                        );
                    }),
                ],

                'free_trial' => [
                    'required',
                    Rule::in([
                        'yes',
                        'no',
                    ]),
                ],
            ]);


            /*
            |--------------------------------------------------------------------------
            | Subscription Plan
            |--------------------------------------------------------------------------
            */

            $plan =
                DB::table(
                    'subscription_plans'
                )

                ->where(
                    'id',
                    $request->subscription_plan_id
                )

                ->where(
                    'is_active',
                    1
                )

                ->first();


            if (!$plan) {

                return response()->json([
                    'status' => false,
                    'message' =>
                        'Selected subscription plan is invalid or inactive.',
                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Check Existing Active Subscription
            |--------------------------------------------------------------------------
            */

            $existingSubscription =
                DB::table(
                    'user_subscriptions'
                )

                ->where(
                    'user_id',
                    $user->id
                )

                ->whereIn(
                    'status',
                    [
                        'trial',
                        'active',
                    ]
                )

                ->first();


            if ($existingSubscription) {

                return response()->json([
                    'status' => false,

                    'message' =>
                        'You already have an active subscription or free trial.',

                ], 422);
            }


            /*
            |--------------------------------------------------------------------------
            | Check Previous Free Trial
            |--------------------------------------------------------------------------
            |
            | A driver should receive the free trial only once.
            |
            */

            if (
                $request->free_trial === 'yes'
            ) {

                $trialAlreadyUsed =
                    DB::table(
                        'user_subscriptions'
                    )

                    ->where(
                        'user_id',
                        $user->id
                    )

                    ->whereNotNull(
                        'trial_start_at'
                    )

                    ->exists();


                if ($trialAlreadyUsed) {

                    return response()->json([
                        'status' => false,

                        'message' =>
                            'Free trial has already been used for this account.',

                    ], 422);
                }


                /*
                |--------------------------------------------------------------------------
                | Plan Must Support Trial
                |--------------------------------------------------------------------------
                */

                if (
                    (int)
                    $plan->trial_days
                    <= 0
                ) {

                    return response()->json([
                        'status' => false,

                        'message' =>
                            'Free trial is not available for the selected plan.',

                    ], 422);
                }
            }


            DB::beginTransaction();


            /*
            |--------------------------------------------------------------------------
            | Free Trial Selected
            |--------------------------------------------------------------------------
            */

            if (
                $request->free_trial === 'yes'
            ) {

                $trialStart =
                    now();

                $trialEnd =
                    now()
                        ->copy()
                        ->addDays(
                            (int)
                            $plan->trial_days
                        );


                $subscriptionStart =
                    null;

                $subscriptionEnd =
                    null;

                $subscriptionStatus =
                    'trial';
            }


            /*
            |--------------------------------------------------------------------------
            | No Free Trial
            |--------------------------------------------------------------------------
            |
            | The actual paid subscription should normally become active only
            | after successful App Store / Play Store payment confirmation.
            |
            */

            else {

                $trialStart =
                    null;

                $trialEnd =
                    null;

                $subscriptionStart =
                    null;

                $subscriptionEnd =
                    null;

                $subscriptionStatus =
                    'pending';
            }


            /*
            |--------------------------------------------------------------------------
            | Create Subscription
            |--------------------------------------------------------------------------
            */

            $subscriptionId =
                DB::table(
                    'user_subscriptions'
                )

                ->insertGetId([

                    'user_id' =>
                        $user->id,

                    'subscription_plan_id' =>
                        $plan->id,

                    /*
                     * Never accept price from mobile.
                     * Always take it from subscription_plans.
                     */
                    'price' =>
                        $plan->price,

                    'currency' =>
                        $plan->currency,

                    'billing_cycle' =>
                        $plan->billing_cycle,

                    'trial_start_at' =>
                        $trialStart,

                    'trial_end_at' =>
                        $trialEnd,

                    'subscription_start_at' =>
                        $subscriptionStart,

                    'subscription_end_at' =>
                        $subscriptionEnd,

                    'status' =>
                        $subscriptionStatus,

                    'auto_renew' =>
                        true,

                    'store' =>
                        null,

                    'transaction_id' =>
                        null,

                    'created_at' =>
                        now(),

                    'updated_at' =>
                        now(),
                ]);


            DB::commit();


            /*
            |--------------------------------------------------------------------------
            | Response
            |--------------------------------------------------------------------------
            */

            return response()->json([

                'status' =>
                    true,

                'message' =>
                    $request->free_trial === 'yes'
                        ? 'Free trial started successfully.'
                        : 'Subscription selected successfully. Payment confirmation is required.',

                'data' => [

                    'subscription_id' =>
                        $subscriptionId,

                    'plan_id' =>
                        $plan->id,

                    'plan_name' =>
                        $plan->name,

                    'price' =>
                        (float)
                        $plan->price,

                    'currency' =>
                        $plan->currency,

                    'billing_cycle' =>
                        $plan->billing_cycle,

                    'free_trial' =>
                        $request->free_trial,

                    'trial_days' =>
                        $request->free_trial === 'yes'
                            ? (int)
                                $plan->trial_days
                            : 0,

                    'trial_start_at' =>
                        $trialStart
                            ? $trialStart
                                ->toDateTimeString()
                            : null,

                    'trial_end_at' =>
                        $trialEnd
                            ? $trialEnd
                                ->toDateTimeString()
                            : null,

                    'subscription_status' =>
                        $subscriptionStatus,
                ],

            ], 201);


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
                    'Unable to create subscription.',
                'error' =>
                    $e->getMessage(),
            ], 500);
        }
    }
}