<?php

namespace App\Filament\Resources\CashRegisterSessions;

use App\Enums\CashRegisterStatus;
use App\Models\CashRegisterSession;
use Filament\Actions\Action;

/**
 * Re-downloads the PDF the POS produces when a register is closed.
 */
class ClosureReportAction
{
    public static function make(): Action
    {
        return Action::make('closure_report')
            ->label('Closure Report')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('primary')
            ->visible(fn (CashRegisterSession $record) => $record->status === CashRegisterStatus::Closed)
            ->url(fn (CashRegisterSession $record) => route('pos.register.sales-report', $record))
            ->openUrlInNewTab();
    }
}
