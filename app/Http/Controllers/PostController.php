<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Post;
use App\Models\PostView;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class PostController extends Controller
{
    /** Length of post_views.user_agent. */
    private const int USER_AGENT_LENGTH = 255;

    /** Cache key prefix of the daily salt for visitor hashes; the date is appended. */
    private const string VISITOR_SALT_KEY = 'post-views:visitor-salt:';

    private const int VISITOR_SALT_LENGTH = 40;

    /** A day's salt must outlive the day; it is useless afterwards. */
    private const int VISITOR_SALT_DAYS = 2;

    /** Relations every post card renders. */
    private const array CARD_RELATIONS = ['user', 'categories'];

    public function home(): View
    {
        $latestPost = Post::published()
            ->with(self::CARD_RELATIONS)
            ->orderByDesc('published_at')
            ->first();

        $popularPosts = Post::published()
            ->with(self::CARD_RELATIONS)
            ->withCount(['votes as upvote_count' => fn (Builder $votes) => $votes->where('is_upvote', true)])
            ->orderByDesc('upvote_count')
            ->orderByDesc('published_at')
            ->limit(3)
            ->get();

        // Readers get posts from the categories they upvoted; guests and readers
        // without such posts get the most viewed ones.
        $user = auth()->user();
        $user = $user instanceof User ? $user : null;
        $recommendedPosts = $user ? $this->recommendedFor($user) : new Collection;

        if ($recommendedPosts->isEmpty()) {
            $recommendedPosts = Post::published()
                ->with(self::CARD_RELATIONS)
                ->withCount('views')
                ->when($user, fn (Builder $posts, User $user) => $this->notVotedBy($posts, $user))
                ->orderByDesc('views_count')
                ->orderByDesc('published_at')
                ->limit(5)
                ->get();
        }

        return view('home', compact('latestPost', 'popularPosts', 'recommendedPosts'));
    }

    /**
     * @return Collection<int, Post>
     */
    private function recommendedFor(User $user): Collection
    {
        return Post::published()
            ->with(self::CARD_RELATIONS)
            ->whereHas('categories.posts.votes', fn (Builder $votes) => $votes
                ->where('user_id', $user->id)
                ->where('is_upvote', true))
            ->tap(fn (Builder $posts) => $this->notVotedBy($posts, $user))
            ->orderByDesc('published_at')
            ->limit(5)
            ->get();
    }

    /**
     * @param  Builder<Post>  $posts
     * @return Builder<Post>
     */
    private function notVotedBy(Builder $posts, User $user): Builder
    {
        return $posts->whereDoesntHave('votes', fn (Builder $votes) => $votes->where('user_id', $user->id));
    }

    public function show(Post $post, Request $request): View
    {
        Gate::authorize('view', $post);

        $prev = Post::query()
            ->published()
            ->where('published_at', '<', $post->published_at)
            ->orderByDesc('published_at')
            ->first();

        $next = Post::query()
            ->published()
            ->where('published_at', '>', $post->published_at)
            ->orderBy('published_at')
            ->first();

        // Admin previews of drafts are not reader views.
        if ($post->isPublished()) {
            PostView::upsert([
                'visitor_hash' => $this->visitorHash($request),
                'user_agent' => Str::limit((string) $request->userAgent(), self::USER_AGENT_LENGTH, ''),
                'post_id' => $post->id,
                'user_id' => $request->user()?->id,
            ], ['post_id', 'visitor_hash'], ['updated_at']);
        }

        return view('post.view', compact('post', 'prev', 'next'));
    }

    /**
     * Same for a visitor all day, unlinkable to the IP address once the day's random salt has expired.
     */
    private function visitorHash(Request $request): string
    {
        $saltKey = self::VISITOR_SALT_KEY.now()->toDateString();
        Cache::add($saltKey, Str::random(self::VISITOR_SALT_LENGTH), now()->addDays(self::VISITOR_SALT_DAYS));

        $user = $request->user();
        $visitor = $user instanceof User
            ? 'user:'.$user->id
            : 'guest:'.$request->ip().'|'.$request->userAgent();

        return hash_hmac('sha256', $visitor, Cache::string($saltKey));
    }

    public function byCategory(Category $category): View
    {
        $posts = $category->posts()
            ->published()
            ->with(self::CARD_RELATIONS)
            ->orderByDesc('published_at')
            ->paginate(10);

        return view('post.index', compact('category', 'posts'));
    }
}
