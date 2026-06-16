<?php
// app/Console/Commands/RunRecurringTransactions.php

namespace App\Console\Commands;

use App\Services\RecurringTransactionService;
use Illuminate\Console\Command;

class RunRecurringTransactions extends Command
{
    protected $signature = 'recurring:run';
    protected $description = 'Jalankan transaksi rutin yang jatuh tempo hari ini';

    public function __construct(private RecurringTransactionService $service)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $created = $this->service->runDueTransactions();

        $this->info('Recurring transactions executed: ' . count($created));

        return self::SUCCESS;
    }
}