<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Notification;
use App\Models\Admin;
use App\Models\DeliveryMan;
use App\Models\Branch;
use App\Http\Resources\Admin\Notification\NotificationResource;
use App\Http\Requests\Admin\Notification\NotificationRequest;
use Illuminate\Support\Facades\DB;
use App\Helpers\NotificationHelper;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;


class NotificationController extends Controller
{
    protected $notificationHelper;

    public function __construct(NotificationHelper $notificationHelper)
    {
        $this->notificationHelper = $notificationHelper;
    }

    public function index(Request $request)
    {
        $status = $request->query('status');
        $page = $request->query('page');
        $perPage = $request->query('per_page');
        $query = $request->query('query');
        $from= $request->from ? Carbon::parse($request->from)->startOfDay() : Notification::min('created_at');
        $to = $request->to ? Carbon::parse($request->to)->endOfDay() : now();

        $queryBuilder = Notification::with('deliverMan','branch','admin')->whereBetween('created_at',[$from,$to])->latest();

                // Filters
                $filters = [
                    'delivery_man_id' => $request->deliveryManUuid
                                 ?DeliveryMan::where('uuid',$request->deliveryManUuid)->value('id') :null,
                    'branch_id' => $request->branchUuid
                                  ?Branch::where('uuid',$request->branchUuid)->value('id') :null,
                    'admin_id' => $request->adminUuid ? User::where('uuid',$request->userUuid)->value('id'):null,
                ];
            
                foreach ($filters as $field => $value) {
                    if (!is_null($value)) {
                        $queryBuilder->where($field, $value);
                    }
                }



        if ($status !== null && in_array($status, ['0', '1'], true)) {
            $queryBuilder->where('status', $status);
        }

        if ($query) {
            $queryBuilder->where('data->title', 'LIKE', "%$query%");
        }

        if ($page !== null || $perPage !== null) {
            $perPage = $perPage ?? config('database_pagination');
            $notifications = $queryBuilder->paginate($perPage, ['*'], 'page', $page);
            $notificationsFormatted = NotificationResource::collection($notifications);

            return successResponse(formatPaginatedData($notifications, $notificationsFormatted, 'notification'));
        } else {
            $notifications = $queryBuilder->get();
            $notificationsFormatted = NotificationResource::collection($notifications);

            return successResponse(['notification' => $notificationsFormatted, 'total' => $queryBuilder->count()]);
        }
    }

    public function store(NotificationRequest $request)
    {
        try {
    
            DB::beginTransaction();
    
            $adminUuids = $request->admin_uuids ?? [];
            $deliveryManUuids = $this->notificationHelper->getDeliveryManUuids($request); 
            $branchUuids = $this->notificationHelper->getBranchUuids($request); 
    
            $fcmTokens = $this->notificationHelper->getFcmTokens($adminUuids, $deliveryManUuids, $branchUuids);
            $fcmTokens = array_filter($fcmTokens, fn($token) => !is_null($token));
    
            if (empty($fcmTokens)) {
                return response()->json([
                    'status' => 'error',
                    'code' => 400,
                    'message' => __('FCM tokens not found.'),
                    'data' => []
                ], 400);
            }
    
            $messageData = $request->message_type === 'static' 
                ? $this->notificationHelper->createStaticMessage($request->message_uuid)
                : $this->notificationHelper->createDynamicMessage($request);
    
            $this->notificationHelper->processUserNotifications($adminUuids, User::class, $messageData, $request->message_type, now());
            $this->notificationHelper->processUserNotifications($deliveryManUuids, DeliveryMan::class, $messageData, $request->message_type, now());
            $this->notificationHelper->processUserNotifications($branchUuids, Branch::class, $messageData, $request->message_type, now());
    
            DB::commit();
    
            return successResponse([], __('Notification created and sent successfully'));
    
        } catch (\Exception $e) {
            DB::rollBack();
            return successResponse(['error' => $e->getMessage()], __('An unexpected error occurred.'), 500);
        }
    }
    


    public function markAsRead($id)
    {
        try {
            $user = Auth::user();
            $notification = Notification::getById($id);
            
            if ($notification) {
                if (
                    $notification->admin_id === $user->id ||
                    $notification->branch_id === $user->branch_id ||
                    $notification->delivery_man_id === $user->id
                ) {
                    $notification->update([
                        'is_read' => 1
                    ]);
    
                    return successResponse([], __('Notification marked as read successfully'));
                } else {
                    return successResponse([], __('Unauthorized to mark this notification as read'), 403);
                }
            } else {
                return successResponse([], __('Notification not found'), 404);
            }
        } catch (\Exception $e) {
            return successResponse(['error' => $e->getMessage()], __('An unexpected error occurred.'), 500);
        }
    }


    public function markAsReadAllNotification()
    {
        $user = Auth::user();
    
        $notifications = Notification::where('admin_id', $user->id)
            ->where('is_read', 0)
            ->update(['is_read' => 1]);
    
        return successResponse([], __('Notification marked as read successfully'));
    }
    
    
    public function notificationPopup(){
        
        $admins_notifications = Notification::whereIn('type', ['new_message_admin', 'new_order_admin','pending order','complaint order'])
                ->Where('admin_id', Auth::user()->id)
        ->latest()
        ->get();

        $notificationsFormatted = NotificationResource::collection($admins_notifications);

        return successResponse($notificationsFormatted);

    }

}
