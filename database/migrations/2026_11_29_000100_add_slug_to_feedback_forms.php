<?php

use App\Support\Slug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A readable share link for every feedback form: /form/{slug}. Built from the title in English letters
 * (Bengali transliterated),
 * editable by staff. Existing forms are backfilled here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedback_forms', function (Blueprint $table) {
            $table->string('slug', 190)->nullable()->unique()->after('title');
        });

        $taken = [];
        foreach (DB::table('feedback_forms')->orderBy('id')->get(['id', 'title']) as $row) {
            $slug = Slug::unique(Slug::latin((string) $row->title, 'form', 60), fn ($s) => isset($taken[$s]), 'form');
            $taken[$slug] = true;
            DB::table('feedback_forms')->where('id', $row->id)->update(['slug' => $slug]);
        }
    }

    public function down(): void
    {
        Schema::table('feedback_forms', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
