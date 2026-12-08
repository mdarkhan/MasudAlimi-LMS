<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FAQ sections + where each answer shows (owner 2026-12-08): the public homepage, the student panel's help page, or
 * both. Existing FAQs stay exactly where they were (public, no section). Votes are one row per student per answer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faq_sections', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('icon', 30)->default('document');
            $table->string('color', 20)->default('emerald');
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('faqs', function (Blueprint $table) {
            $table->foreignId('faq_section_id')->nullable()->after('id')->constrained('faq_sections')->nullOnDelete();
            $table->enum('audience', ['public', 'students', 'both'])->default('public')->after('answer');
            $table->index(['audience', 'is_published']);
        });

        Schema::create('faq_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faq_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('helpful');
            $table->timestamps();
            $table->unique(['faq_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faq_votes');
        Schema::table('faqs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('faq_section_id');
            $table->dropIndex(['audience', 'is_published']);
            $table->dropColumn('audience');
        });
        Schema::dropIfExists('faq_sections');
    }
};
