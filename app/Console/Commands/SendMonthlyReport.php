<?php

namespace App\Console\Commands;

use App\Services\Stats\MonthlyReportService;
use App\Support\Features;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class SendMonthlyReport extends Command
{
    protected $signature = 'reports:monthly {--month= : YYYY-MM (default: last month)} {--force : send even if already sent}';

    protected $description = "Email last month's activity report to the staff notice list";

    public function handle(MonthlyReportService $reports): int
    {
        if (! Features::on('monthly_report') && ! $this->option('force')) {
            $this->warn('Monthly report is switched off (Admin → Features).');

            return self::SUCCESS;
        }
        $month = $this->option('month') ? CarbonImmutable::createFromFormat('Y-m', $this->option('month'))->startOfMonth() : CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth();
        $this->info($reports->sendFor($month, (bool) $this->option('force')) ? 'Report sent for '.$month->format('Y-m') : 'Already sent for '.$month->format('Y-m'));

        return self::SUCCESS;
    }
}
