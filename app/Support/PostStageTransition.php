<?php

namespace App\Support;

use App\Events\PostCompletedEvent;
use App\Models\Post;
use App\Models\Stage;
use App\Models\Webhook;
use App\Notifications\PostCompletedNotification;
use App\Notifications\PostStatusChangedNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;

class PostStageTransition
{
    /**
     * Move a post to a stage (optionally repositioning it). When the stage actually
     * changes, notify the author + voters: a richer "completed" notification (plus the
     * PostCompletedEvent) when it newly enters a complete-type stage, otherwise a generic
     * status-change notification.
     */
    public static function apply(Post $post, Stage $stage, ?int $position = null): void
    {
        $wasComplete = $post->completed();
        $previousStageId = $post->stage_id;

        $post->stage_id = $stage->id;

        if ($position === null) {
            $post->save();
        } else {
            DB::transaction(fn () => self::placeInColumn($post, $stage, $position));
        }

        if ((int) $previousStageId === (int) $stage->id) {
            return;
        }

        WebhookDispatcher::dispatch($post->client_id, Webhook::EVENT_POST_STATUS_CHANGED, $post->toWebhookPayload());

        SlackNotifier::notify($post->client_id, '🔄 *'.SlackNotifier::escape($post->title).'* moved to *'.SlackNotifier::escape($stage->name)."*\n{$post->path}");

        if (! $wasComplete && $stage->isComplete()) {
            static::notifyAudience(
                $post,
                fn ($isOwner) => new PostCompletedNotification($post, isOwner: $isOwner),
            );

            WebhookDispatcher::dispatch($post->client_id, Webhook::EVENT_POST_COMPLETED, $post->toWebhookPayload());

            PostCompletedEvent::dispatch($post);

            return;
        }

        static::notifyAudience(
            $post,
            fn ($isOwner) => new PostStatusChangedNotification($post, $stage, isOwner: $isOwner),
        );
    }

    /**
     * Save the post at a position of its kanban column, and give each post of
     * the column its number.
     */
    private static function placeInColumn(Post $post, Stage $stage, int $position): void
    {
        // This write changes no value. It locks the stages, so a second move
        // waits and reads the order that the first one saved. MySQL locks the
        // stages of all the projects, because client_id has no index. A write is
        // necessary because SQLite ignores lockForUpdate(), and with PHP 8.3 it
        // refuses a transaction that reads before another one writes.
        Stage::query()
            ->where('client_id', $post->client_id)
            ->toBase()
            ->update(['client_id' => $post->client_id]);

        $post->save();

        $ids = Post::query()->where('stage_id', $stage->id)->onKanban($post->board_id)->whereKeyNot($post->id)->pluck('id')->all();
        array_splice($ids, $position, 0, [$post->id]);

        foreach (array_chunk($ids, 500, true) as $chunk) {
            $cases = collect($chunk)->map(fn (int $id, int $index) => "WHEN {$id} THEN {$index}")->implode(' ');

            // The base query does not change updated_at.
            Post::query()
                ->whereKey($chunk)
                ->toBase()
                ->update(['stage_position' => DB::raw("CASE id {$cases} END")]);
        }

        $post->stage_position = array_search($post->id, $ids, true);
        $post->syncOriginalAttribute('stage_position');
    }

    /**
     * Notify the post author and every unique voter (excluding the author).
     *
     * @param  callable(bool): Notification  $factory
     */
    private static function notifyAudience(Post $post, callable $factory): void
    {
        $post->contact?->notify($factory(true));

        $post->votes()
            ->when($post->contact, fn ($query) => $query->where('contact_id', '!=', $post->contact->id))
            ->with(['contact'])
            ->get()
            ->unique('contact_id')
            ->each(fn ($vote) => $vote->contact?->notify($factory(false)));
    }
}
