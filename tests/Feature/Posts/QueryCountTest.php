<?php

use App\Models\Category;
use App\Models\Post;
use App\Models\UpvoteDownvote;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * Posts with their own author and category, so lazy loading would cost a query per post.
 */
function postsInOwnCategories(int $count): void
{
    Post::factory()->count($count)->has(Category::factory())->hasViews(1)->create();
}

function queriesFor(string $url, ?User $user = null): int
{
    if ($user) {
        actingAs($user);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    get($url)->assertOk();
    DB::disableQueryLog();

    return count(DB::getQueryLog());
}

test('the home page runs the same number of queries for few and many posts', function () {
    postsInOwnCategories(1);
    $few = queriesFor(route('home'));

    postsInOwnCategories(8);
    $many = queriesFor(route('home'));

    expect($many)->toBe($few);
});

test('the home page with recommendations for a reader runs the same number of queries for few and many posts', function () {
    $reader = User::factory()->create();
    $category = Category::factory()->create();
    UpvoteDownvote::factory()->for($reader)->for(Post::factory()->hasAttached($category))->create();

    Post::factory()->hasAttached($category)->create();
    $few = queriesFor(route('home'), $reader);

    Post::factory()->count(8)->hasAttached($category)->create();
    $many = queriesFor(route('home'), $reader);

    expect($many)->toBe($few);
});

test('the category page runs the same number of queries for few and many posts', function () {
    $category = Category::factory()->create();

    Post::factory()->hasAttached($category)->create();
    $few = queriesFor(route('by-category', $category));

    Post::factory()->count(8)->hasAttached($category)->create();
    $many = queriesFor(route('by-category', $category));

    expect($many)->toBe($few);
});
