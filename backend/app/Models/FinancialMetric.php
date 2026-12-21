<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialMetric extends Model
{
    protected $fillable = [
        'bank_id', 'fiscal_year', 'period_end', 'metric_key', 'value', 'currency',
        'reported_value', 'reported_unit', 'scope', 'source_report_id', 'source_page', 'source_column', 'note',
    ];

    protected $casts = ['value' => 'float', 'period_end' => 'date:Y-m-d'];

    public const LABELS = [
        'interest_income' => 'Interest income',
        'interest_expense' => 'Interest expense',
        'net_interest_income' => 'Net interest income',
        'profit_before_tax' => 'Profit before tax',
        'income_tax' => 'Income tax expense',
        'net_profit' => 'Net profit (after tax)',
        'total_assets' => 'Total assets',
        'loans_net' => 'Loans and advances to customers (net)',
        'customer_deposits' => 'Deposits from customers',
        'total_liabilities' => 'Total liabilities',
        'total_equity' => 'Total equity',
    ];

    public function bank(): BelongsTo
    {
        return $this->belongsTo(Bank::class);
    }

    public function sourceReport(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'source_report_id');
    }
}
