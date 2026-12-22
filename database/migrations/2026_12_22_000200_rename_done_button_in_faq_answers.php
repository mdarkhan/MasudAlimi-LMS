<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The class button "শোনা শেষ" is now called "সম্পন্ন" (a class may be video): FAQ answers that name the button follow it. */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('"শোনা শেষ"', '"সম্পন্ন"');
    }

    public function down(): void
    {
        $this->rename('"সম্পন্ন"', '"শোনা শেষ"');
    }

    private function rename(string $from, string $to): void
    {
        DB::table('faqs')->where('answer', 'like', '%'.$from.'%')
            ->update(['answer' => DB::raw('REPLACE(answer, '.DB::getPdo()->quote($from).', '.DB::getPdo()->quote($to).')')]);
    }
};
