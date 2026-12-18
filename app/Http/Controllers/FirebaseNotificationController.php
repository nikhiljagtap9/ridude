<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Auth;
use Kreait\Firebase\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;

use Google\Auth\ApplicationDefaultCredentials;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;

class FirebaseNotificationController extends Controller
{
    protected $auth;
    protected $messaging;

    protected $projectId;
    protected $serviceAccountPath;

    public function __construct()
    {
        // $factory = (new Factory)
            // ->withServiceAccount(storage_path('app/firebase/bizz-4313f-firebase-adminsdk-fbsvc-be0850885b.json'));

        // $this->messaging = $factory->createMessaging();

        // $this->projectId = config('firebase.project_id'); // put in config/firebase.php
        $this->projectId = 'ridude-app-516105'; // put in config/firebase.php
        $this->serviceAccountPath = storage_path('app/firebase/ridude-app-516105-firebase-adminsdk-fbsvc-1a8e759c7a.json');
    }

     /**
     * Send FCM notification to a topic
     *
     * @param string $topic  // e.g., "news"
     * @param string $title
     * @param string $body
     * @param array  $data   // optional key-value data
     */
    // public function sendTopicNotification(string $topic, string $title, string $body, array $data = [])
    // {
    //     $message = CloudMessage::withTarget('topic', $topic)
    //         ->withNotification([
    //             'title' => $title,
    //             'body' => $body,
    //         ])
    //         ->withData($data);

    //     return $this->messaging->send($message);
    // }

    public function sendTopicNotification2(
        string $title,
        string $body,
        string $imageUrl,
        string $source,
        string $action,
        string $actionDestination,
        string $topic,
    ) {
        // Multi-language support
        // $title = $language === 'en' ? $postData['noti_head_en'] : $postData['noti_head_es'];
        // $body  = $language === 'en' ? $postData['noti_des_en'] : $postData['noti_des_es'];

        // Set Google credentials
        putenv('GOOGLE_APPLICATION_CREDENTIALS=' . $this->serviceAccountPath);
        $scopes = ['https://www.googleapis.com/auth/firebase.messaging'];
        $credentials = ApplicationDefaultCredentials::getCredentials($scopes);

        // Prepare payload
        $data = [
            'title' => $title,
            'body' => $body,
            'image' => $imageUrl,
            'action' => $action,
            'action_destination' => $actionDestination,
        ];

        $iosData = $data;
        $iosData['sound'] = 'default';

        // Android or iOS payload
        if ($source === 'android') {
            $message = [
                'message' => [
                    'topic' => $topic,
                    'data' => $data
                ]
            ];
        } else {
            $message = [
                'message' => [
                    'topic' => $topic,
                    'notification' => [
                        'title' => $title,
                        'body' => $body,
                        'image' => $imageUrl
                    ],
                    'data' => [
                        'action' => $action,
                        'action_destination' => $actionDestination
                    ],
                    'android' => [
                        'priority' => 'high'
                    ],
                    'apns' => [
                        'payload' => [
                            'aps' => [
                                'alert' => $iosData,
                                'sound' => 'default.wav',
                                'badge' => 1,
                                'mutable-content' => 1
                            ]
                        ]
                    ]
                ]
            ];
        }
        // echo  json_encode($message); 
        // die;
        // Send via HTTP v1 API
        $url = "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send";
        $client = new Client();

        try {
            $response = $client->post($url, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $credentials->fetchAuthToken()['access_token'],
                    'Content-Type' => 'application/json',
                ],
                'json' => $message,
            ]);

            return true; // success

        } catch (RequestException $e) {
            if ($e->hasResponse()) {
                // return 'Error: ' . $e->getResponse()->getBody();
                $error = 'Error: ' . $e->getResponse()->getBody();
            }
            // return 'Error: ' . $e->getMessage();
            $error = 'Error: ' . $e->getMessage();
            \Log::error('Failed to send Notification.', [
                'message' => $error ?? 'No response message',
            ]);
            return $error;
        }
    }


    // public function sendSingleNotificationOLD(
    //     string $title,
    //     string $body,
    //     string $imageUrl,
    //     string $source,
    //     string $action,
    //     string $actionDestination,
    //     string $token,
    // ) {
    //     // Multi-language support
    //     // $title = $language === 'en' ? $postData['noti_head_en'] : $postData['noti_head_es'];
    //     // $body  = $language === 'en' ? $postData['noti_des_en'] : $postData['noti_des_es'];

    //     // Set Google credentials
    //     putenv('GOOGLE_APPLICATION_CREDENTIALS=' . $this->serviceAccountPath);
    //     $scopes = ['https://www.googleapis.com/auth/firebase.messaging'];
    //     $credentials = ApplicationDefaultCredentials::getCredentials($scopes);

    //     // Prepare payload
    //     $data = [
    //         'title' => $title,
    //         'body' => $body,
    //         'image' => $imageUrl,
    //         'action' => $action,
    //         'action_destination' => $actionDestination,
    //     ];

    //     $iosData = $data;
    //     $iosData['sound'] = 'default';

    //     // Android or iOS payload
    //     if ($source === 'android') {
    //         $message = [
    //             'message' => [
    //                 'token' => $token,
    //                 'data' => $data
    //             ]
    //         ];
    //     } else {
    //         $message = [
    //             'message' => [
    //                 'token' => $token,
    //                 'notification' => [
    //                     'title' => $title,
    //                     'body' => $body,
    //                     'image' => $imageUrl
    //                 ],
    //                 'apns' => [
    //                     'payload' => [
    //                         'aps' => [
    //                             'alert' => $iosData,
    //                             'sound' => 'default.wav',
    //                             'badge' => 1,
    //                             'mutable-content' => 1
    //                         ]
    //                     ]
    //                 ]
    //             ]
    //         ];
    //     }

    //     // Send via HTTP v1 API
    //     $url = "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send";
    //     $client = new Client();

    //     try {
    //         $response = $client->post($url, [
    //             'headers' => [
    //                 'Authorization' => 'Bearer ' . $credentials->fetchAuthToken()['access_token'],
    //                 'Content-Type' => 'application/json',
    //             ],
    //             'json' => $message,
    //         ]);

    //         return true; // success

    //     } catch (RequestException $e) {
    //         if ($e->hasResponse()) {
    //             // return 'Error: ' . $e->getResponse()->getBody();
    //             $error = 'Error: ' . $e->getResponse()->getBody();
    //         }
    //         // return 'Error: ' . $e->getMessage();
    //         $error = 'Error: ' . $e->getMessage();
    //         \Log::error('Failed to send Notification.', [
    //             'message' => $error ?? 'No response message',
    //         ]);
    //         return $error;
    //     }
    // }

    public function sendSingleNotification(
    string $title,
    string $body,
    string $imageUrl,
    string $source,
    string $action,
    string $actionDestination,
    string $token,
) {
    /*
    |--------------------------------------------------------------------------
    | Set Google Credentials
    |--------------------------------------------------------------------------
    */

    putenv(
        'GOOGLE_APPLICATION_CREDENTIALS='
        . $this->serviceAccountPath
    );


    $scopes = [
        'https://www.googleapis.com/auth/firebase.messaging'
    ];


    $credentials =
        ApplicationDefaultCredentials::getCredentials(
            $scopes
        );


    /*
    |--------------------------------------------------------------------------
    | Prepare Notification Data
    |--------------------------------------------------------------------------
    */

    $data = [
        'title' =>
            $title,

        'body' =>
            $body,

        'image' =>
            $imageUrl,

        'action' =>
            $action,

        'action_destination' =>
            $actionDestination,
    ];


    $iosData =
        $data;

    $iosData['sound'] =
        'default';


    /*
    |--------------------------------------------------------------------------
    | Android / iOS Payload
    |--------------------------------------------------------------------------
    */

    if (
    strtolower($source)
    === 'android'
    ) {

        $message = [

            'message' => [

                'token' =>
                    $token,

                'notification' => [

                    'title' =>
                        $title,

                    'body' =>
                        $body,
                ],

                'data' =>
                    $data,

                'android' => [

                    'priority' =>
                        'high',

                    'notification' => [

                        'sound' =>
                            'default',
                    ],
                ],
            ],
        ];

    } else {

        $message = [

            'message' => [

                'token' =>
                    $token,

                'notification' => [

                    'title' =>
                        $title,

                    'body' =>
                        $body,

                    'image' =>
                        $imageUrl,
                ],

                'data' =>
                    $data,

                'apns' => [

                    'payload' => [

                        'aps' => [

                            'alert' => [

                                'title' =>
                                    $title,

                                'body' =>
                                    $body,
                            ],

                            'sound' =>
                                'default',

                            'badge' =>
                                1,

                            'mutable-content' =>
                                1,
                        ],
                    ],
                ],
            ],
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | FCM HTTP v1
    |--------------------------------------------------------------------------
    */

    $url =
        "https://fcm.googleapis.com/v1/projects/"
        . $this->projectId
        . "/messages:send";


    $client =
        new Client();


    try {

        /*
        |--------------------------------------------------------------------------
        | Google OAuth Access Token
        |--------------------------------------------------------------------------
        */

        $authToken =
            $credentials
                ->fetchAuthToken();


        if (
            empty(
                $authToken['access_token']
            )
        ) {

            throw new \Exception(
                'Unable to generate Firebase access token.'
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Send Notification
        |--------------------------------------------------------------------------
        */

        $response =
            $client->post(
                $url,
                [
                    'headers' => [

                        'Authorization' =>
                            'Bearer '
                            . $authToken[
                                'access_token'
                            ],

                        'Content-Type' =>
                            'application/json',

                        'Accept' =>
                            'application/json',
                    ],

                    'json' =>
                        $message,

                    /*
                     * Important:
                     * Allow us to read FCM error response
                     * without Guzzle throwing 4xx/5xx exception.
                     */
                    'http_errors' =>
                        false,
                ]
            );


        /*
        |--------------------------------------------------------------------------
        | Read Response
        |--------------------------------------------------------------------------
        */

        $statusCode =
            $response
                ->getStatusCode();


        $responseBody =
            (string)
            $response
                ->getBody();


        /*
        |--------------------------------------------------------------------------
        | Success
        |--------------------------------------------------------------------------
        */

        if (
            $statusCode >= 200
            &&
            $statusCode < 300
        ) {

            \Log::info(
                'Notification sent successfully.',
                [
                    'token' =>
                        $token,

                    'source' =>
                        $source,

                    'response' =>
                        $responseBody,
                ]
            );


            return true;
        }


        /*
        |--------------------------------------------------------------------------
        | Firebase Error
        |--------------------------------------------------------------------------
        */

        $error =
            'Firebase Error ['
            . $statusCode
            . ']: '
            . $responseBody;


        \Log::error(
            'Failed to send notification.',
            [
                'status_code' =>
                    $statusCode,

                'response' =>
                    $responseBody,

                'token' =>
                    $token,
            ]
        );


        return $error;


    } catch (\Throwable $e) {

        /*
        |--------------------------------------------------------------------------
        | Exception
        |--------------------------------------------------------------------------
        */

        $error =
            'Error: '
            . $e->getMessage();


        \Log::error(
            'Failed to send notification.',
            [
                'message' =>
                    $e->getMessage(),

                'file' =>
                    $e->getFile(),

                'line' =>
                    $e->getLine(),
            ]
        );


        return $error;
    }
}


    // public function sendSingleNoti2(
    //     string $title,
    //     string $body,
    //     string $imageUrl,
    //     string $source,
    //     string $action,
    //     string $actionDestination,
    //     string $token,
    // ) {
    //     // Set Google credentials
    //     putenv('GOOGLE_APPLICATION_CREDENTIALS=' . $this->serviceAccountPath);
    //     $scopes = ['https://www.googleapis.com/auth/firebase.messaging'];
    //     $credentials = ApplicationDefaultCredentials::getCredentials($scopes);

    //     // Prepare payload
    //     $data = [
    //         'title' => $title,
    //         'body' => $body,
    //         'image' => $imageUrl,
    //         'action' => $action,
    //         'action_destination' => $actionDestination,
    //     ];

    //     $iosData = $data;
    //     $iosData['sound'] = 'default';

    //     // Android or iOS payload
    //     if ($source === 'android') {
    //         $message = [
    //             'message' => [
    //                 'token' => $token,
    //                 'data' => $data
    //             ]
    //         ];
    //     } else {
    //         $message = [
    //             'message' => [
    //                 'token' => $token,
    //                 'notification' => [
    //                     'title' => $title,
    //                     'body' => $body,
    //                     'image' => $imageUrl
    //                 ],
    //                 'data' => [
    //                     'action' => $action,
    //                     'action_destination' => $actionDestination
    //                 ],
    //                 'android' => [
    //                     'priority' => 'high'
    //                 ],
    //                 'apns' => [
    //                     'payload' => [
    //                         'aps' => [
    //                             'alert' => $iosData,
    //                             'sound' => 'default.wav',
    //                             'badge' => 1,
    //                             'mutable-content' => 1
    //                         ]
    //                     ]
    //                 ]
    //             ]
    //         ];
    //     }
    //     // echo  json_encode($message); 
    //     // die;
    //     // Send via HTTP v1 API
    //     $url = "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send";
    //     $client = new Client();

    //     try {
    //         $response = $client->post($url, [
    //             'headers' => [
    //                 'Authorization' => 'Bearer ' . $credentials->fetchAuthToken()['access_token'],
    //                 'Content-Type' => 'application/json',
    //             ],
    //             'json' => $message,
    //         ]);

    //         return true; // success

    //     } catch (RequestException $e) {
    //         if ($e->hasResponse()) {
    //             // return 'Error: ' . $e->getResponse()->getBody();
    //             $error = 'Error: ' . $e->getResponse()->getBody();
    //         }
    //         // return 'Error: ' . $e->getMessage();
    //         $error = 'Error: ' . $e->getMessage();
    //         \Log::error('Failed to send Notification.', [
    //             'message' => $error ?? 'No response message',
    //         ]);
    //         return $error;
    //     }
    // }

    // public function sendFcmNotification(
    //     string $title,
    //     string $body,
    //     string $imageUrl,
    //     string $source,
    //     string $action,
    //     string $actionDestination,
    //     string $topic,
    // ) {
    //     // Multi-language support
    //     // $title = $language === 'en' ? $postData['noti_head_en'] : $postData['noti_head_es'];
    //     // $body  = $language === 'en' ? $postData['noti_des_en'] : $postData['noti_des_es'];

    //     // Set Google credentials
    //     putenv('GOOGLE_APPLICATION_CREDENTIALS=' . $this->serviceAccountPath);
    //     $scopes = ['https://www.googleapis.com/auth/firebase.messaging'];
    //     $credentials = ApplicationDefaultCredentials::getCredentials($scopes);

    //     // Prepare payload
    //     $data = [
    //         'title' => $title,
    //         'body' => $body,
    //         'image' => $imageUrl,
    //         'action' => $action,
    //         'action_destination' => $actionDestination,
    //     ];

    //     $iosData = $data;
    //     $iosData['sound'] = 'default';

    //     // Android or iOS payload
    //     if ($source === '2') {
    //         $message = [
    //             'message' => [
    //                 'token' => $topic,
    //                 'data' => $data
    //             ]
    //         ];
    //     } else {
    //         $message = [
    //             'message' => [
    //                 'token' => $topic,
    //                 'notification' => [
    //                     'title' => $title,
    //                     'body' => $body,
    //                     'image' => $imageUrl
    //                 ],
    //                 'apns' => [
    //                     'payload' => [
    //                         'aps' => [
    //                             'alert' => $iosData,
    //                             'sound' => 'default.wav',
    //                             'badge' => 1,
    //                             'mutable-content' => 1
    //                         ]
    //                     ]
    //                 ]
    //             ]
    //         ];
    //     }

    //     // Send via HTTP v1 API
    //     $url = "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send";
    //     $client = new Client();

    //     try {
    //         $response = $client->post($url, [
    //             'headers' => [
    //                 'Authorization' => 'Bearer ' . $credentials->fetchAuthToken()['access_token'],
    //                 'Content-Type' => 'application/json',
    //             ],
    //             'json' => $message,
    //         ]);

    //         return true; // success

    //     } catch (RequestException $e) {
    //         if ($e->hasResponse()) {
    //             // return 'Error: ' . $e->getResponse()->getBody();
    //             $error = 'Error: ' . $e->getResponse()->getBody();
    //         }
    //         // return 'Error: ' . $e->getMessage();
    //         $error = 'Error: ' . $e->getMessage();
    //         \Log::error('Failed to send Notification.', [
    //             'message' => $error ?? 'No response message',
    //         ]);
    //         return $error;
    //     }
    // }

}
