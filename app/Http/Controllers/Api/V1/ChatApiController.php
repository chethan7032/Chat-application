<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ChMessage as Message;
use App\Models\ChatBlock;
use App\Models\User;
use App\Services\ChatPolicyService;
use Chatify\Facades\ChatifyMessenger as Chatify;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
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

        if ($authUser->id !== $toUserId) {
            Chatify::push("private-chatify.{$toUserId}", 'messaging', [
                'from_id' => $authUser->id,
                'to_id' => $toUserId,
                'message' => [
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
}
