<?php

use App\Models\Post;
use App\Models\PostView;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\travel;
use function Pest\Laravel\withHeader;
use function Pest\Laravel\withServerVariables;

test('a guest view is recorded without a user', function () {
    $post = Post::factory()->create();

    withHeader('User-Agent', 'PestBrowser/1.0')->get(route('view', $post))->assertOk();

    expect(PostView::sole()->only(['post_id', 'user_id', 'user_agent']))
        ->toBe(['post_id' => $post->id, 'user_id' => null, 'user_agent' => 'PestBrowser/1.0']);
});

test('a reader view is recorded with the reader', function () {
    $reader = User::factory()->create();
    $post = Post::factory()->create();

    actingAs($reader)->get(route('view', $post))->assertOk();

    expect(PostView::sole()->user_id)->toBe($reader->id);
});

test('repeat visits by the same visitor on the same day count once', function () {
    $post = Post::factory()->create();

    get(route('view', $post));
    get(route('view', $post));

    expect(PostView::where('post_id', $post->id)->count())->toBe(1);
});

test('the same visitor counts again on the next day', function () {
    $post = Post::factory()->create();

    get(route('view', $post));
    travel(1)->days();
    get(route('view', $post));

    expect(PostView::where('post_id', $post->id)->count())->toBe(2);
});

test('guests on different addresses and signed-in readers count separately', function () {
    $post = Post::factory()->create();

    withServerVariables(['REMOTE_ADDR' => '203.0.113.1'])->get(route('view', $post));
    withServerVariables(['REMOTE_ADDR' => '203.0.113.2'])->get(route('view', $post));
    actingAs(User::factory()->create())->get(route('view', $post));
    actingAs(User::factory()->create())->get(route('view', $post));

    expect(PostView::where('post_id', $post->id)->count())->toBe(4);
});

test('no IP address is stored', function () {
    $post = Post::factory()->create();

    withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->get(route('view', $post))->assertOk();

    expect(Schema::hasColumn('post_views', 'ip_address'))->toBeFalse()
        ->and(PostView::sole()->visitor_hash)->toMatch('/^[0-9a-f]{64}$/')
        ->and(json_encode(PostView::sole()->getAttributes()))->not->toContain('203.0.113.7');
});

test('the migration drops stored IP addresses and keeps every existing view', function () {
    $migration = require database_path('migrations/2026_11_24_000001_replace_post_view_ip_with_visitor_hash.php');
    assert($migration instanceof Migration && method_exists($migration, 'up') && method_exists($migration, 'down'));
    $migration->down();

    $post = Post::factory()->create();
    foreach (['203.0.113.1', '203.0.113.1', '203.0.113.2'] as $ip) {
        DB::table('post_views')->insert(['post_id' => $post->id, 'ip_address' => $ip, 'user_agent' => 'Old/1.0']);
    }

    $migration->up();

    expect(Schema::hasColumn('post_views', 'ip_address'))->toBeFalse()
        ->and(PostView::where('post_id', $post->id)->count())->toBe(3);
})->skip(fn () => DB::getDriverName() !== 'sqlite', 'Schema changes end the test transaction on MariaDB.');

test('drafts and scheduled posts record no view', function (string $state) {
    $post = postInState($state);

    get(route('view', $post))->assertNotFound();

    expect(PostView::count())->toBe(0);
})->with(['draft', 'scheduled']);

test('a view is recorded for clients without or with a very long user agent', function (?string $agent) {
    $post = Post::factory()->create();

    withHeader('User-Agent', (string) $agent)->get(route('view', $post))->assertOk();

    expect(mb_strlen(PostView::sole()->user_agent))->toBeLessThanOrEqual(255);
})->with([
    'none' => [''],
    'long' => [str_repeat('Mozilla/5.0 ', 40)],
]);
