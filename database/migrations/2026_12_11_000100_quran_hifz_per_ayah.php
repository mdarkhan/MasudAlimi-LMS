<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hifz per verse (owner 2026-12-11): a reader marks each verse memorised on its own, instead of "memorised up to
 * verse N". Every existing "up to N" row becomes verses 1..N, so nobody loses progress; then the old table goes.
 * Only surah/verse numbers are stored — never Quran text or audio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quran_hifz_ayahs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('surah');
            $table->unsignedSmallInteger('ayah');
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'surah', 'ayah']);
        });

        if (Schema::hasTable('quran_hifz')) {
            DB::table('quran_hifz')->orderBy('id')->each(function ($row) {
                $rows = [];
                for ($a = 1; $a <= (int) $row->memorized; $a++) {
                    $rows[] = ['user_id' => $row->user_id, 'surah' => $row->surah, 'ayah' => $a, 'created_at' => $row->updated_at];
                }
                foreach (array_chunk($rows, 500) as $chunk) {
                    DB::table('quran_hifz_ayahs')->insertOrIgnore($chunk);
                }
            });
            Schema::drop('quran_hifz');
        }
    }

    public function down(): void
    {
        Schema::create('quran_hifz', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('surah');
            $table->unsignedSmallInteger('memorized');
            $table->timestamp('updated_at')->nullable();
            $table->unique(['user_id', 'surah']);
        });
        // Best effort: the old shape can only hold a count, so each surah keeps how many verses were marked.
        DB::table('quran_hifz_ayahs')->selectRaw('user_id, surah, COUNT(*) AS n, MAX(created_at) AS at')
            ->groupBy('user_id', 'surah')->orderBy('user_id')->get()
            ->each(fn ($r) => DB::table('quran_hifz')->insert(['user_id' => $r->user_id, 'surah' => $r->surah, 'memorized' => $r->n, 'updated_at' => $r->at]));
        Schema::drop('quran_hifz_ayahs');
    }
};
