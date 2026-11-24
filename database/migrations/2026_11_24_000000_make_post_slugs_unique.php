<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two posts with the same slug made the second one unreachable. Existing duplicates keep their
 * first post's slug, the others get their id appended; slugs are shortened to fit an index.
 */
return new class extends Migration
{
    private const int SLUG_LENGTH = 255;

    public function up(): void
    {
        $this->deduplicateSlugs();

        Schema::table('posts', function (Blueprint $table) {
            $table->string('slug', self::SLUG_LENGTH)->change();
            $table->unique('slug');
        });
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->string('slug', 2048)->change();
        });
    }

    private function deduplicateSlugs(): void
    {
        /** @var array<int, string> $slugs post id => slug, oldest post first */
        $slugs = DB::table('posts')->orderBy('id')->pluck('slug', 'id')->all();

        $taken = [];
        $renamed = [];

        foreach ($slugs as $id => $slug) {
            $unique = mb_substr($slug, 0, self::SLUG_LENGTH);

            // MariaDB compares slugs case-insensitively.
            for ($suffix = "-{$id}"; isset($taken[mb_strtolower($unique)]); $suffix .= "-{$id}") {
                $unique = mb_substr($slug, 0, self::SLUG_LENGTH - mb_strlen($suffix)).$suffix;
            }

            $taken[mb_strtolower($unique)] = true;

            if ($unique !== $slug) {
                $renamed[$id] = $unique;
            }
        }

        foreach ($renamed as $id => $slug) {
            DB::table('posts')->where('id', $id)->update(['slug' => $slug]);
        }
    }
};
