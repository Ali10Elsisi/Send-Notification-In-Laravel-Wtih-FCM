<?php

namespace App\Http\Resources\Admin\Notification;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\Admin\DeliveryMan\DeliveryMenResource;
use App\Http\Resources\Admin\Branch\BranchResource;
use App\Http\Resources\Admin\User\UserResource;

class NotificationResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {


        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'data' => json_decode($this->data,true),
            'is_read' => $this->is_read,
            'deliveryMan' => new DeliveryMenResource($this->whenLoaded('deliverMan')),
            'branch' => new BranchResource($this->whenLoaded('branch')),
            'admin' => new UserResource($this->whenLoaded('admin')),
            'notification_type' => $this->type,
            'send_date'=>$this->created_at->format('Y-m-d H:i:s'),
            'order_id'=>$this->order_id,
            'is_success' => $this->is_success,

        ];
    }
}
