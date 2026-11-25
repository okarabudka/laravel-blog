<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The user agent was stored next to every view but never read; together with the date it narrows down who a guest is.
 * The visitor hash already covers it, so the column and its data are dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('post_views', function (Blueprint $table) {
            $table->dropColumn('user_agent');
        });
    }

    public function down(): void
    {
        Schema::table('post_views', function (Blueprint $table) {
            // The stored user agents are gone for good.
            $table->string('user_agent', 255)->default('');
        });
    }
};
