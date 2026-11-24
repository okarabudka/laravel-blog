<?php

namespace App\Livewire;

use App\Models\Comment;
use App\Models\Post;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Validate;
use Livewire\Component;

class CommentCreate extends Component
{
    /** Comments a reader may post per minute. */
    public const int COMMENTS_PER_MINUTE = 5;

    #[Validate('required|string|max:2000')]
    public string $comment = '';

    public Post $post;

    public function render(): View
    {
        return view('livewire.comment-create');
    }

    public function createComment(): void
    {
        $user = auth()->user();

        if (! $user) {
            $this->redirectRoute('login');

            return;
        }

        // The policy only refuses readers who have not verified their email yet.
        if ($user->cannot('create', Comment::class)) {
            $this->redirectRoute('verification.notice');

            return;
        }

        $this->validate();

        // Comments arrive through Livewire's shared update route, so the limit lives here and not on a route.
        $key = 'comments:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::COMMENTS_PER_MINUTE)) {
            throw new ThrottleRequestsException('Too many comments. Please wait a minute.');
        }
        RateLimiter::hit($key);

        $this->post->comments()->create([
            'comment' => $this->comment,
            'user_id' => $user->id,
        ]);

        $this->reset('comment');
        $this->dispatch('comment-created');
    }
}
