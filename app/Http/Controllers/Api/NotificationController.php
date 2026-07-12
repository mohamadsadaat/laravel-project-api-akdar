<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ApiData;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['per_page' => ['nullable', 'integer', 'between:1,50']]);
        $notifications = $request->user()->notifications()->latest()->paginate($data['per_page'] ?? 20)->withQueryString();

        return response()->json(ApiData::paginated($notifications, fn (DatabaseNotification $notification) => $this->notification($notification)));
    }

    public function read(Request $request, DatabaseNotification $notification)
    {
        $notification = $request->user()->notifications()->findOrFail($notification->id);
        $notification->markAsRead();

        return response()->json(['data' => $this->notification($notification->fresh())]);
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications->markAsRead();

        return response()->json(['message' => 'All notifications have been marked as read.']);
    }

    private function notification(DatabaseNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'data' => $notification->data,
            'read_at' => ApiData::date($notification->read_at),
            'created_at' => ApiData::date($notification->created_at),
        ];
    }
}
