<?php

use App\Filament\Pages\MyAttendance;
use App\Filament\Resources\Attendances\Pages\EditAttendance;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\User;
use App\Models\ZkDevice;
use App\Services\ZkAttendanceService;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->admin = User::factory()->create();

    foreach (['ViewAny:Attendance', 'View:Attendance', 'Update:Attendance', 'View:MyAttendance'] as $name) {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        $this->admin->givePermissionTo($name);
    }

    actingAs($this->admin);
    Filament::setCurrentPanel(Filament::getPanel('tos'));
});

function latePunch(string $time): Attendance
{
    $device = ZkDevice::create(['serial_number' => 'LATE-TEST', 'name' => 'Test', 'is_active' => true]);
    $employee = Employee::create(['name' => 'Late Tester', 'biometric_pin' => '9901', 'is_active' => true]);

    app(ZkAttendanceService::class)->processLine($device, "9901\t2026-12-01 {$time}\t0\t1");

    return Attendance::where('employee_id', $employee->id)->firstOrFail();
}

it('marks biometric punches late after 8:00 plus the grace period', function (string $time, string $status) {
    expect(latePunch($time)->status->value)->toBe($status);
})->with([
    ['07:59:00', 'present'],
    ['08:10:00', 'present'],
    ['08:10:01', 'late'],
    ['08:45:00', 'late'],
]);

it('uses the same rule for My Attendance clock-ins', function (string $time, string $status) {
    $employee = Employee::where('user_id', $this->admin->id)->first()
        ?? Employee::create(['name' => 'Web Clocker', 'user_id' => $this->admin->id, 'is_active' => true]);
    $this->travelTo(Carbon::parse("2026-12-01 {$time}", 'Asia/Manila'));

    Livewire::test(MyAttendance::class)->call('clockIn');

    expect(Attendance::where('employee_id', $employee->id)->firstOrFail()->status->value)->toBe($status);
})->with([
    ['08:05:00', 'present'],
    ['08:30:00', 'late'],
]);

it('keeps a hand-corrected biometric day when attendance is synced again', function () {
    $attendance = latePunch('17:48:00');

    Livewire::test(EditAttendance::class, ['record' => $attendance->id])
        ->fillForm(['time_in' => '08:00', 'time_out' => '17:48', 'status' => 'present'])
        ->call('save')
        ->assertHasNoFormErrors();

    app(ZkAttendanceService::class)->recalculateBiometricAttendance();

    $attendance->refresh();
    expect($attendance->status->value)->toBe('present')
        ->and(substr($attendance->time_in, 0, 5))->toBe('08:00');
});
