<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Post views stored the reader's raw IP address. They now store a daily visitor hash instead, so a visit counts once
 * per visitor, post and day. Stored IP addresses are dropped; each existing row keeps counting as one view.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('post_views', function (Blueprint $table) {
            $table->char('visitor_hash', 64)->nullable()->after('id');
        });

        // The row id cannot clash with a 64-character hash and keeps old views distinct.
        DB::table('post_views')->update(['visitor_hash' => DB::raw('id')]);

        Schema::table('post_views', function (Blueprint $table) {
            $table->dropColumn('ip_address');
            $table->char('visitor_hash', 64)->nullable(false)->change();
            $table->unique(['post_id', 'visitor_hash']);
        });
    }

    public function down(): void
    {
        Schema::table('post_views', function (Blueprint $table) {
            $table->dropUnique(['post_id', 'visitor_hash']);
            $table->dropColumn('visitor_hash');
            // The addresses are gone for good.
            $table->string('ip_address', 55)->default('');
        });
    }
};
