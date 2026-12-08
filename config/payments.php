<?php

use App\Services\Payments\FlutterwaveDriver;
use App\Services\Payments\PayPalDriver;
use App\Services\Payments\PaystackDriver;
use App\Services\Payments\StripeDriver;

return [

    /*
    |--------------------------------------------------------------------------
    | Default Payment Driver
    |--------------------------------------------------------------------------
    |
    | Per-branch override lives in branches.settings -> payment_driver.
    | Additional drivers register here and in PaymentService::forBranch().
    |
    */

    'default' => env('PAYMENT_DRIVER', 'paystack'),

    'drivers' => [
        'paystack' => PaystackDriver::class,
        'flutterwave' => FlutterwaveDriver::class,
        'stripe' => StripeDriver::class,
        'paypal' => PayPalDriver::class,
    ],

];
