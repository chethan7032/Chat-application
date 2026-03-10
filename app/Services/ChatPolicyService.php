<?php

namespace App\Services;

use App\Models\ChatBlock;
use App\Models\User;

class ChatPolicyService
{
    public function canChat(int $userId, int $targetUserId): bool
    {
        if ($userId === $targetUserId) {
            return false;
        }

        return ! ChatBlock::query()
            ->where(function ($query) use ($userId, $targetUserId) {
                $query->where('blocker_id', $userId)
                    ->where('blocked_id', $targetUserId);
            })
            ->orWhere(function ($query) use ($userId, $targetUserId) {
                $query->where('blocker_id', $targetUserId)
                    ->where('blocked_id', $userId);
            })
            ->exists();
    }

    public function getAllowedUserIds(int $userId): array
    {
        $disallowed = $this->getDisallowedUserIds($userId);
        $disallowed[] = $userId;

        return User::query()
            ->whereNotIn('id', array_unique($disallowed))
            ->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    public function getBlockedByMeIds(int $userId): array
    {
        return ChatBlock::query()
            ->where('blocker_id', $userId)
            ->pluck('blocked_id')
            ->map(static fn ($id) => (int) $id)
            ->all();
    }

    private function getDisallowedUserIds(int $userId): array
    {
        $blockedByMe = ChatBlock::query()
            ->where('blocker_id', $userId)
            ->pluck('blocked_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        $blockedMe = ChatBlock::query()
            ->where('blocked_id', $userId)
            ->pluck('blocker_id')
            ->map(static fn ($id) => (int) $id)
            ->all();

        return array_values(array_unique(array_merge($blockedByMe, $blockedMe)));
    }
}
