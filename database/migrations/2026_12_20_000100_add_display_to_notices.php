<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notices get a title, a tone, a button and where they appear (owner 2026-12-20): a scrolling line under the
 * public header and/or the card on the homepage / student dashboard. Existing notices keep showing as cards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->string('title', 150)->nullable()->after('id');
            $table->string('body', 3000)->change();
            $table->string('tone', 12)->default('info')->after('body');      // announcement | info | urgent
            $table->boolean('show_card')->default(true)->after('tone');
            $table->boolean('show_ticker')->default(false)->after('show_card');
            $table->string('link_url', 500)->nullable()->after('show_ticker');
            $table->string('link_label', 60)->nullable()->after('link_url');
        });
    }

    public function down(): void
    {
        Schema::table('notices', function (Blueprint $table) {
            $table->dropColumn(['title', 'tone', 'show_card', 'show_ticker', 'link_url', 'link_label']);
        });
    }
};
