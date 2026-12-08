<?php

namespace App\Filament\Resources\Attendances\Pages;

use App\Filament\Resources\Attendances\AttendanceResource;
use App\Models\Attendance;
use App\Services\ZkAttendanceService;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditAttendance extends EditRecord
{
    protected static string $resource = AttendanceResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (! empty($data['time_in']) && ! empty($data['time_out'])) {
            $data['total_hours'] = Attendance::calculateWorkedHours($data['time_in'], $data['break_out'] ?? null, $data['break_in'] ?? null, $data['time_out']);
        }

        // Days still carrying the exact device remark are rebuilt from raw
        // punches on every sync, which would undo this correction.
        if (($data['remarks'] ?? null) === ZkAttendanceService::BIOMETRIC_REMARK) {
            $data['remarks'] = ZkAttendanceService::BIOMETRIC_REMARK.' (edited by hand)';
        }

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
