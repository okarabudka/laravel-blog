<?php

use App\Models\Post;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

test('the database rejects a second post with the same slug', function () {
    Post::factory()->create(['slug' => 'same']);

    expect(fn () => Post::factory()->create(['slug' => 'same']))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('the migration keeps the first slug and renames later duplicates', function () {
    $migration = require database_path('migrations/2026_11_24_000000_make_post_slugs_unique.php');
    assert($migration instanceof Migration && method_exists($migration, 'up') && method_exists($migration, 'down'));
    $migration->down();

    $first = Post::factory()->create(['slug' => 'same']);
    $second = Post::factory()->create(['slug' => 'same']);
    $clash = Post::factory()->create(['slug' => "same-{$second->id}"]);
    $long = Post::factory()->create(['slug' => str_repeat('a', 300)]);

    $migration->up();

    expect($first->fresh()?->slug)->toBe('same')
        ->and($second->fresh()?->slug)->toBe("same-{$second->id}")
        ->and($clash->fresh()?->slug)->toBe("same-{$second->id}-{$clash->id}")
        ->and($long->fresh()?->slug)->toBe(str_repeat('a', 255));
})->skip(fn () => DB::getDriverName() !== 'sqlite', 'Schema changes end the test transaction on MariaDB.');
