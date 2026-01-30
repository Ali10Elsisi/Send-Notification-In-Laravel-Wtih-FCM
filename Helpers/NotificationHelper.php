<?php

namespace App\Helpers;

use App\Models\Admin;
use App\Models\DeliveryMan;
use App\Models\Branch;
use App\Models\Message;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Api\Admin\DeliveryManActivityLogController;


class NotificationHelper
{
    public function createStaticMessage($messageUuid)
    {
        $message = Message::where('uuid', $messageUuid)->first();

        if (!$message) {
            throw new \Exception('Message not found');
        }

        return [
            'title' => $message->title,
            'body' => $message->body,
            'title_ar' => $message->title_ar,
            'body_ar' => $message->body_ar,
        ];
    }


    public function createDynamicMessage($request)
    {
        return [
            'title' => $request->title,
            'body' => $request->body,
            'title_ar' => $request->title_ar,
            'body_ar' => $request->body_ar
        ];
    }

    public function processUserNotifications(array $userUuids, string $userType, array $data, string $type, $createdAt ,$orderId = null ,$shiftId = null)
    {
        $tokens = [];
        foreach ($userUuids as $userUuid) {
            $user = $userType::where('uuid', $userUuid)->first();

            if ($user && $user->fcm_token) {
                $tokens[]=$user->fcm_token;
                $userLang = $user->device_lang;

                $title = $userLang === 'en' ? $data['title'] ?? $data['title_ar'] : $data['title_ar'] ?? $data['title'];
                $body = $userLang === 'en' ? $data['body'] ?? $data['body_ar'] : $data['body_ar'] ?? $data['body'];

                if ($title || $body) {
                    try {

                        $notification = Notification::createModel([
                            'data' => [
                                'title' => $title,
                                'body' => $body,
                                'sound' => path('notify/preview.mp3'),
                                "order_uuid"=>$data['order_uuid']??"",
                                "oprt"=>$data['oprt']??'',
                        "date"=>$data['date']??'',
                        "status"=>$data['status']??''
                            ],
                            'is_read' => 0,
                            'admin_id' => $userType === User::class ? $user->id : null,
                            'delivery_man_id' => $userType === DeliveryMan::class ? $user->id : null,
                            'branch_id' => $userType === Branch::class ? $user->id : null,
                            'type' => $type,
                            'order_id' => $orderId,
                            'is_success'=> 1,
                            'user_fcm_token' => $user->fcm_token,
                            'shift_id' => $shiftId,

                        ]);

                        $notificationId = $notification->id;

                        $notificationDetails[] = [
                            'notification_id' => $notification->id,
                            'token' => $user->fcm_token,
                            'title' => $title,
                            'body' => $body
                        ];
                        // if($user->fcm_token) {

                        //     $items = $this->sendFirebaseNotification(
                        //         [$user->fcm_token],
                        //         $title,
                        //         $body,
                        //         $type,
                        //         $notificationId,
                        //         $createdAt
                        //     );
                        // }

                    }
                    catch (\Exception $e) {


                        Log::error('Failed to process notification', [
                            'user_uuid' => $userUuid,
                            'exception' => $e->getMessage(),
                        ]);
                    }
                } else {

                    Log::warning('No valid message data for user', [
                        'user_uuid' => $userUuid,
                    ]);
                }
            } else {
                Log::warning('No FCM token found for user', [
                    'user_uuid' => $userUuid,
                ]);
            }
        }

        if (!empty($tokens)) {
            $data_send=[];
            if(isset($data['order_uuid'])){
                $data_send["order_uuid"]=$data['order_uuid'];
            }
            if(isset($data['oprt'])){
                $data_send["oprt"]=$data['oprt'];
            }
            if(isset($data['status'])){
                $data_send["status"]=$data['status'];
            }
            if(isset($data['date'])){
                $data_send["date"]=$data['date'];
            }



            $response =  $this->sendFirebaseNotification(
                $tokens,
                $title,
                $body,
                $type,
                $notificationId,
                $createdAt,
                $data_send

            );

            $parsedResponse = json_decode($response, true);

            if (isset($parsedResponse['failedTokens']) && !empty($parsedResponse['failedTokens'])) {
                $failedTokens = collect($parsedResponse['failedTokens'])
                    ->map(function ($tokenObject) {
                        return $tokenObject['token'] ?? null;
                    })
                    ->filter()
                    ->toArray();

                if (!empty($failedTokens)) {
                    foreach ($notificationDetails as $detail) {
                        if (in_array($detail['token'], $failedTokens)) {
                            Notification::where('id', $detail['notification_id'])
                                ->update(['is_success' => 0]);
                        }
                    }

                }
            }
// dd($response);
            // $response = json_decode($response, true);
            // $failedTokens = $response['failedTokens'] ?? [];
            // // dd($failedTokens);
            // $fcmTokens = collect($failedTokens)->map(function ($tokenObject) {
            //     return $tokenObject['token'] ?? null;
            // })->filter()->toArray();



            // Update the status for the delivery men with failed tokens
            // if (!empty($fcmTokens)) {
            //     DeliveryMan::whereIn('fcm_token', $fcmTokens)->whereNull('final_status')->update([
            //         'is_online' => 0,
            //     ]);
                // Update notifications for failed tokens

            //     // Activity log for delivery man
            //     $deliveryMenList = DeliveryMan::whereIn('fcm_token', $fcmTokens)
            //         ->whereNull('final_status')
            //         ->get();
            //     foreach ($deliveryMenList as $deliveryMan) {
            //         DeliveryManActivityLogController::cahngeIsOnline($deliveryMan,
            //         'Change the status when sending a notification and found the delivery man offline while marked as online in the database, so he was set to offline.',
            //         'تغيير الحالة عند إرسال اشعار وجدنا أن المندوب غير متصل بينما هو مسجل في قاعدة البيانات كمتصل، لذلك تم تحويله إلى أوفلاين في قاعدة البيانات.');
            //     }
            // }



        }
        return $response??null;


    }

    public function sendFirebaseNotification(array $tokens, string $title, string $body, string $type, $notificationId, $createdAt,$data=[])
    {
        $url = config('services.firebase.url');

        $payload = [
            'tokens' => $tokens,
            'title' => $title,
            'body' => $body,
            'type' => $type,
            'notification_id' => (string) $notificationId,
            'created_at' => $createdAt,
            "data"=>$data
        ];


        $curl = curl_init();

        curl_setopt_array($curl, array(
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_POSTFIELDS =>json_encode($payload),
            CURLOPT_HTTPHEADER => array(
                'Content-Type: application/json'
            ),
        ));

        $response = curl_exec($curl);

        curl_close($curl);

        Log::info('send firebase notification: ' . now() . $response);

      //  dd($response);

       // dd($response);

return $response;
    //    return Http::post($url, $payload);
    }

    public function getDeliveryManUuids($request): array
    {
        $deliveryManUuids = [];

        if ($request->has('country_uuids') && is_array($request->country_uuids)) {
            $deliveryManUuids = array_merge($deliveryManUuids, DeliveryMan::whereHas('teams.zone.city.country', function($query) use ($request) {
                $query->whereIn('countries.uuid', $request->country_uuids);
            })->pluck('uuid')->toArray());
        }

        if ($request->has('city_uuids') && is_array($request->city_uuids)) {
            $deliveryManUuids = array_merge($deliveryManUuids, DeliveryMan::whereHas('teams.zone.city', function($query) use ($request) {
                $query->whereIn('cities.uuid', $request->city_uuids);
            })->pluck('uuid')->toArray());
        }

        if ($request->has('zone_uuids') && is_array($request->zone_uuids)) {
            $deliveryManUuids = array_merge($deliveryManUuids, DeliveryMan::whereHas('teams.zone', function($query) use ($request) {
                $query->whereIn('zones.uuid', $request->zone_uuids);
            })->pluck('uuid')->toArray());
        }

        if ($request->has('company_uuids') && is_array($request->company_uuids)) {
            $deliveryManUuids = array_merge($deliveryManUuids, DeliveryMan::whereHas('teams.classification.company', function($query) use ($request) {
                $query->whereIn('companies.uuid', $request->company_uuids);
            })->pluck('uuid')->toArray());
        }

        if ($request->has('classification_uuids') && is_array($request->classification_uuids)) {
            $deliveryManUuids = array_merge($deliveryManUuids, DeliveryMan::whereHas('teams.classification', function($query) use ($request) {
                $query->whereIn('classifications.uuid', $request->classification_uuids);
            })->pluck('uuid')->toArray());
        }

        if ($request->has('team_uuids') && is_array($request->team_uuids)) {
            $deliveryManUuids = array_merge($deliveryManUuids, DeliveryMan::whereHas('teams', function($query) use ($request) {
                $query->whereIn('teams.uuid', $request->team_uuids);
            })->pluck('uuid')->toArray());
        }

        if (is_array($request->delivery_man_uuids)) {
            $additionalUuids = $request->delivery_man_uuids;
            $deliveryManUuids = array_merge($deliveryManUuids, $additionalUuids);
        }

        return array_unique($deliveryManUuids);
    }

    public function getBranchUuids($request): array
    {
        $branchUuids = $request->branch_uuids ?? [];

        if ($request->has('vendor_uuids') && is_array($request->vendor_uuids)) {
            $branchUuids = array_merge($branchUuids, Branch::whereHas('vendor', function($query) use ($request) {
                $query->whereIn('uuid', $request->vendor_uuids);
            })->pluck('uuid')->toArray());
        }

        return array_unique($branchUuids);
    }


    public function getFcmTokens(array $adminUuids = [], array $deliveryManUuids = [], array $branchUuids = [])
    {
        $tokens = [];

        if (!empty($adminUuids)) {
            $tokens = array_merge($tokens, $this->getFcmTokensForModel($adminUuids, User::class));
        }
        if (!empty($deliveryManUuids)) {
            $tokens = array_merge($tokens, $this->getFcmTokensForModel($deliveryManUuids, DeliveryMan::class));
        }
        if (!empty($branchUuids)) {
            $tokens = array_merge($tokens, $this->getFcmTokensForModel($branchUuids, Branch::class));
        }

        Log::info('FCM tokens retrieved:', [
            'adminTokens' => $tokens,
            'deliveryManTokens' => $tokens ?? [],
            'branchTokens' => $tokens ?? []
        ]);

        return array_unique(array_filter($tokens));
    }

    public function getFcmTokensForModel(array $uuids, $model)
    {
        if($model == "App\Models\Branch" ){
            return $model::whereIn('uuid', $uuids)
            ->where(function ($query) {
                $query->whereNotNull('fcm_token')
                      ->orWhereNotNull('device_token');
            })
            ->pluck('fcm_token')
            ->merge($model::whereIn('uuid', $uuids)
                ->whereNotNull('device_token')
                ->pluck('device_token'))
            ->filter() // Remove empty values
            ->unique() // Ensure unique values
            ->toArray();
        }
        return $model::whereIn('uuid', $uuids)
            ->whereNotNull('fcm_token')
            ->pluck('fcm_token')
            ->toArray();
    }

}

