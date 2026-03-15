<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChFavorite;
use App\Models\ChMessage as Message;
use App\Models\ChatBlock;
use App\Models\User;
use App\Services\ChatPolicyService;
use Chatify\Facades\ChatifyMessenger as Chatify;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Pusher\Pusher;
use Symfony\Component\HttpFoundation\Response;

class ChatApiController extends Controller
{
    public function __construct(private readonly ChatPolicyService $chatPolicy)
    {
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'Invalid credentials.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $token = $user->createToken('chat-api-token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'avatar' => $user->avatar ?? null,
                'active_status' => (bool) ($user->active_status ?? 0),
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }

    public function contacts(Request $request): JsonResponse
    {
        $authUser = $request->user();
        $allowedUserIds = $this->chatPolicy->getAllowedUserIds($authUser->id);

        if (empty($allowedUserIds)) {
            return response()->json([
                'contacts' => [],
                'total' => 0,
                'current_page' => 1,
                'last_page' => 1,
            ]);
        }

        $perPage = (int) $request->integer('per_page', 20);

        $users = Message::query()
            ->join('users', function ($join) {
                $join->on('ch_messages.from_id', '=', 'users.id')
                    ->orOn('ch_messages.to_id', '=', 'users.id');
            })
            ->where(function ($query) use ($authUser) {
                $query->where('ch_messages.from_id', $authUser->id)
                    ->orWhere('ch_messages.to_id', $authUser->id);
            })
            ->where('users.id', '!=', $authUser->id)
            ->whereIn('users.id', $allowedUserIds)
            ->selectRaw('users.id, users.name, users.email, users.avatar, users.active_status, MAX(ch_messages.created_at) as last_message_time')
            ->groupBy('users.id', 'users.name', 'users.email', 'users.avatar', 'users.active_status')
            ->orderByDesc('last_message_time')
            ->paginate($perPage);

        return response()->json([
            'contacts' => $users->items(),
            'total' => $users->total(),
            'current_page' => $users->currentPage(),
            'last_page' => $users->lastPage(),
            'per_page' => $users->perPage(),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $authUser = $request->user();
        $queryTerm = trim((string) $request->query('query', ''));

        if ($queryTerm === '') {
            return response()->json([
                'users' => [],
                'total' => 0,
                'current_page' => 1,
                'last_page' => 1,
            ]);
        }

        $allowedUserIds = $this->chatPolicy->getAllowedUserIds($authUser->id);

        if (empty($allowedUserIds)) {
            return response()->json([
                'users' => [],
                'total' => 0,
                'current_page' => 1,
                'last_page' => 1,
            ]);
        }

        $perPage = (int) $request->integer('per_page', 20);

        $users = User::query()
            ->whereIn('id', $allowedUserIds)
            ->where(function ($query) use ($queryTerm) {
                $query->where('name', 'LIKE', "%{$queryTerm}%")
                    ->orWhere('email', 'LIKE', "%{$queryTerm}%");
            })
            ->paginate($perPage);

        return response()->json([
            'users' => $users->items(),
            'total' => $users->total(),
            'current_page' => $users->currentPage(),
            'last_page' => $users->lastPage(),
            'per_page' => $users->perPage(),
        ]);
    }

    public function fetchMessages(Request $request, User $user): JsonResponse
    {
        $authUser = $request->user();

        if (! $this->chatPolicy->canChat($authUser->id, $user->id)) {
            return response()->json([
                'message' => 'You are not allowed to access this conversation.',
            ], Response::HTTP_FORBIDDEN);
        }

        $perPage = (int) $request->integer('per_page', 30);

        $messages = Message::query()
            ->where(function ($query) use ($authUser, $user) {
                $query->where('from_id', $authUser->id)
                    ->where('to_id', $user->id);
            })
            ->orWhere(function ($query) use ($authUser, $user) {
                $query->where('from_id', $user->id)
                    ->where('to_id', $authUser->id);
            })
            ->latest('created_at')
            ->paginate($perPage);

        $formatted = collect($messages->items())
            ->reverse()
            ->values()
            ->map(function ($message) use ($authUser) {
                return [
                    'id' => $message->id,
                    'from_id' => $message->from_id,
                    'to_id' => $message->to_id,
                    'body' => $message->body,
                    'attachment' => $message->attachment ? json_decode($message->attachment, true) : null,
                    'seen' => (bool) $message->seen,
                    'created_at' => $message->created_at,
                    'is_sender' => (int) $message->from_id === (int) $authUser->id,
                ];
            });

        return response()->json([
            'messages' => $formatted,
            'total' => $messages->total(),
            'current_page' => $messages->currentPage(),
            'last_page' => $messages->lastPage(),
            'per_page' => $messages->perPage(),
        ]);
    }

    public function sendMessage(Request $request): JsonResponse
    {
        $authUser = $request->user();

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'message' => ['nullable', 'string', 'max:5000', 'required_without:file'],
            'file' => ['nullable', 'file', 'max:' . (config('chatify.attachments.max_upload_size', 8) * 1024)],
        ]);

        $toUserId = (int) $validated['user_id'];

        if (! $this->chatPolicy->canChat($authUser->id, $toUserId)) {
            return response()->json([
                'message' => 'You are not allowed to chat with this user.',
            ], Response::HTTP_FORBIDDEN);
        }

        $attachment = null;
        $attachmentPayload = null;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $allowedExtensions = array_merge(
                config('chatify.attachments.allowed_images', []),
                config('chatify.attachments.allowed_files', [])
            );
            $extension = strtolower((string) $file->getClientOriginalExtension());

            if (! in_array($extension, $allowedExtensions, true)) {
                return response()->json([
                    'message' => 'File extension is not allowed.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            $newName = (string) Str::uuid() . '.' . $extension;
            $oldName = htmlentities(trim((string) $file->getClientOriginalName()), ENT_QUOTES, 'UTF-8');

            $file->storeAs(
                config('chatify.attachments.folder', 'attachments'),
                $newName,
                config('chatify.storage_disk_name', 'public')
            );

            $attachmentPayload = [
                'new_name' => $newName,
                'old_name' => $oldName,
            ];
            $attachment = json_encode($attachmentPayload);
        }

        $message = Message::query()->create([
            'from_id' => $authUser->id,
            'to_id' => $toUserId,
            'body' => htmlentities(trim((string) ($validated['message'] ?? '')), ENT_QUOTES, 'UTF-8'),
            'attachment' => $attachment,
            'seen' => false,
        ]);

        $messageData = Chatify::parseMessage($message);

        if ($authUser->id !== $toUserId) {
            Chatify::push("private-chatify.{$toUserId}", 'messaging', [
                'from_id' => $authUser->id,
                'to_id' => $toUserId,
                // Chatify web expects rendered HTML in "message".
                'message' => Chatify::messageCard($messageData, true),
                // Flutter clients consume structured payload from "message_data".
                'message_data' => [
                    'id' => $message->id,
                    'from_id' => $message->from_id,
                    'to_id' => $message->to_id,
                    'body' => $message->body,
                    'attachment' => $attachmentPayload,
                    'seen' => (bool) $message->seen,
                    'created_at' => $message->created_at,
                ],
            ]);
        }

        return response()->json([
            'message' => [
                'id' => $message->id,
                'from_id' => $message->from_id,
                'to_id' => $message->to_id,
                'body' => $message->body,
                'attachment' => $attachmentPayload,
                'seen' => (bool) $message->seen,
                'created_at' => $message->created_at,
            ],
            'status' => 'sent',
        ], Response::HTTP_CREATED);
    }

    public function markSeen(Request $request, User $user): JsonResponse
    {
        $authUser = $request->user();

        if (! $this->chatPolicy->canChat($authUser->id, $user->id)) {
            return response()->json([
                'message' => 'You are not allowed to access this conversation.',
            ], Response::HTTP_FORBIDDEN);
        }

        $updated = Message::query()
            ->where('from_id', $user->id)
            ->where('to_id', $authUser->id)
            ->where('seen', false)
            ->update(['seen' => true]);

        if ($updated > 0 && $authUser->id !== $user->id) {
            Chatify::push("private-chatify.{$user->id}", 'seen', [
                'from_id' => $authUser->id,
                'to_id' => $user->id,
                'updated_count' => $updated,
            ]);
        }

        return response()->json([
            'updated_count' => $updated,
            'status' => true,
        ]);
    }

    public function blockUser(Request $request, User $user): JsonResponse
    {
        $authUser = $request->user();

        if ($authUser->id === $user->id) {
            return response()->json([
                'message' => 'You cannot block yourself.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        ChatBlock::query()->firstOrCreate([
            'blocker_id' => $authUser->id,
            'blocked_id' => $user->id,
        ]);

        return response()->json([
            'blocked_user_id' => $user->id,
            'status' => 'blocked',
        ]);
    }

    public function unblockUser(Request $request, User $user): JsonResponse
    {
        $authUser = $request->user();

        ChatBlock::query()
            ->where('blocker_id', $authUser->id)
            ->where('blocked_id', $user->id)
            ->delete();

        return response()->json([
            'blocked_user_id' => $user->id,
            'status' => 'unblocked',
        ]);
    }

    public function blockedUsers(Request $request): JsonResponse
    {
        $authUser = $request->user();

        $users = User::query()
            ->whereIn('id', $this->chatPolicy->getBlockedByMeIds($authUser->id))
            ->get(['id', 'name', 'email', 'avatar']);

        return response()->json([
            'users' => $users,
            'total' => $users->count(),
        ]);
    }

    // ─── New endpoints ────────────────────────────────────────────────────────

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = User::query()->create([
            'name'     => $validated['name'],
            'email'    => $validated['email'],
            'password' => $validated['password'],
        ]);

        event(new Registered($user));

        $token = $user->createToken('chat-api-token')->plainTextToken;

        return response()->json([
            'token'      => $token,
            'token_type' => 'Bearer',
            'user'       => [
                'id'            => $user->id,
                'name'          => $user->name,
                'email'         => $user->email,
                'avatar'        => $user->avatar ?? null,
                'active_status' => (bool) ($user->active_status ?? 0),
            ],
        ], Response::HTTP_CREATED);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'id'              => $user->id,
            'name'            => $user->name,
            'email'           => $user->email,
            'avatar'          => $user->avatar ?? null,
            'active_status'   => (bool) ($user->active_status ?? 0),
            'dark_mode'       => (bool) ($user->dark_mode ?? 0),
            'messenger_color' => $user->messenger_color ?? null,
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $authUser = $request->user();

        $validated = $request->validate([
            'name'  => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', 'unique:users,email,' . $authUser->id],
        ]);

        if (isset($validated['email']) && $validated['email'] !== $authUser->email) {
            $validated['email_verified_at'] = null;
        }

        $authUser->update($validated);

        return response()->json([
            'id'    => $authUser->id,
            'name'  => $authUser->name,
            'email' => $authUser->email,
        ]);
    }

    public function updateAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,gif', 'max:4096'],
        ]);

        $authUser = $request->user();
        $disk     = config('chatify.storage_disk_name', 'public');
        $folder   = 'users-avatar';

        // Delete old avatar if it is not the default
        if ($authUser->avatar && $authUser->avatar !== 'avatar.png') {
            Storage::disk($disk)->delete($folder . '/' . $authUser->avatar);
        }

        $file      = $request->file('avatar');
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $newName   = (string) Str::uuid() . '.' . $extension;

        $file->storeAs($folder, $newName, $disk);

        $authUser->update(['avatar' => $newName]);

        return response()->json([
            'avatar' => $newName,
        ]);
    }

    public function setActiveStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'boolean'],
        ]);

        $request->user()->update(['active_status' => (int) $validated['status']]);

        return response()->json([
            'active_status' => (bool) $validated['status'],
        ]);
    }

    public function pusherAuth(Request $request): JsonResponse
    {
        $authUser = $request->user();

        $validated = $request->validate([
            'channel_name' => ['required', 'string'],
            'socket_id'    => ['required', 'string'],
        ]);

        $channelName = $validated['channel_name'];
        $socketId    = $validated['socket_id'];

        $allowedPrivate  = 'private-chatify.' . $authUser->id;
        $allowedPresence = 'presence-activeStatus';

        if ($channelName !== $allowedPrivate && $channelName !== $allowedPresence) {
            return response()->json(['message' => 'Forbidden.'], Response::HTTP_FORBIDDEN);
        }

        $cfg = config('chatify.pusher');

        $pusher = new Pusher(
            $cfg['key'],
            $cfg['secret'],
            $cfg['app_id'],
            $cfg['options']
        );

        if ($channelName === $allowedPresence) {
            $auth = $pusher->authorizeChannel(
                $channelName,
                $socketId,
                ['user_id' => (string) $authUser->id, 'user_info' => ['name' => $authUser->name]]
            );
        } else {
            $auth = $pusher->authorizeChannel($channelName, $socketId);
        }

        return response()->json(json_decode($auth, true));
    }

    public function getFavorites(Request $request): JsonResponse
    {
        $authUser = $request->user();

        $favoriteIds = ChFavorite::query()
            ->where('user_id', $authUser->id)
            ->pluck('favorite_id')
            ->toArray();

        $users = User::query()
            ->whereIn('id', $favoriteIds)
            ->get(['id', 'name', 'email', 'avatar', 'active_status']);

        return response()->json([
            'favorites' => $users,
            'total'     => $users->count(),
        ]);
    }

    public function toggleFavorite(Request $request): JsonResponse
    {
        $authUser = $request->user();

        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $favoriteId = (int) $validated['user_id'];

        $existing = ChFavorite::query()
            ->where('user_id', $authUser->id)
            ->where('favorite_id', $favoriteId)
            ->first();

        if ($existing) {
            $existing->delete();
            $status = 'removed';
        } else {
            ChFavorite::query()->create([
                'user_id'     => $authUser->id,
                'favorite_id' => $favoriteId,
            ]);
            $status = 'added';
        }

        return response()->json([
            'favorite_user_id' => $favoriteId,
            'status'           => $status,
        ]);
    }

    public function deleteMessage(Request $request, string $messageId): JsonResponse
    {
        $authUser = $request->user();

        $message = Message::query()->where('id', $messageId)->first();

        if (! $message) {
            return response()->json(['message' => 'Message not found.'], Response::HTTP_NOT_FOUND);
        }

        if ((int) $message->from_id !== (int) $authUser->id) {
            return response()->json(['message' => 'You can only delete your own messages.'], Response::HTTP_FORBIDDEN);
        }

        // Delete attachment file if present
        if ($message->attachment) {
            $attachment = json_decode($message->attachment, true);
            if (! empty($attachment['new_name'])) {
                Storage::disk(config('chatify.storage_disk_name', 'public'))
                    ->delete(config('chatify.attachments.folder', 'attachments') . '/' . $attachment['new_name']);
            }
        }

        $message->delete();

        return response()->json([
            'message_id' => $messageId,
            'status'     => 'deleted',
        ]);
    }

    public function deleteConversation(Request $request, User $user): JsonResponse
    {
        $authUser = $request->user();

        if (! $this->chatPolicy->canChat($authUser->id, $user->id)) {
            return response()->json(['message' => 'Conversation not accessible.'], Response::HTTP_FORBIDDEN);
        }

        Message::query()
            ->where(function ($query) use ($authUser, $user) {
                $query->where('from_id', $authUser->id)->where('to_id', $user->id);
            })
            ->orWhere(function ($query) use ($authUser, $user) {
                $query->where('from_id', $user->id)->where('to_id', $authUser->id);
            })
            ->delete();

        return response()->json([
            'with_user_id' => $user->id,
            'status'       => 'deleted',
        ]);
    }
}
