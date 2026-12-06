<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationCountResource;
use App\Http\Resources\NotificationResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    use ResolvesPerPage;

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $query = $user->notifications();

        if ($request->string('filter')->toString() === 'unread') {
            $query->whereNull('read_at');
        }

        $notifications = $query
            ->orderByDesc('created_at')
            ->paginate($this->perPage($request));

        return NotificationResource::collection($notifications)->additional([
            'meta' => [
                'unread' => $user->notifications()->whereNull('read_at')->count(),
            ],
        ]);
    }

    public function unreadCount(Request $request): JsonResource
    {
        /** @var User $user */
        $user = $request->user();

        return new NotificationCountResource($user->notifications()->whereNull('read_at')->count());
    }

    public function read(Request $request, string $notification): NotificationResource
    {
        /** @var User $user */
        $user = $request->user();

        // Scoped lookup: a foreign id is indistinguishable from a missing one.
        /** @var DatabaseNotification $model */
        $model = $user->notifications()->whereKey($notification)->firstOrFail();

        if ($model->read_at === null) {
            $model->forceFill(['read_at' => now()])->save();
        }

        return new NotificationResource($model->refresh());
    }

    public function readAll(Request $request): NotificationCountResource
    {
        /** @var User $user */
        $user = $request->user();

        $user->unreadNotifications()->update(['read_at' => now()]);

        // The client uses this value as the badge count, so it must be the
        // number of notifications still unread after the update.
        return new NotificationCountResource(
            $user->notifications()->whereNull('read_at')->count(),
        );
    }
}
