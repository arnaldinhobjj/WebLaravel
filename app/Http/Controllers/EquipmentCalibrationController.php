<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Models\EquipmentCalibration;
use App\Services\Files\FileStore;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records a calibration of a piece of equipment, with its certificate. A
 * failed calibration takes the equipment out of use until it is repaired
 * and calibrated again.
 */
class EquipmentCalibrationController extends Controller
{
    public function store(Request $request, Equipment $equipment, FileStore $files): RedirectResponse
    {
        $data = $request->validateWithBag('calibration', [
            'calibrated_on' => ['required', 'date', 'before_or_equal:today'],
            'every_months' => ['required', 'integer', 'min:1', 'max:60'],
            'result' => ['required', 'in:passed,failed'],
            'certificate_number' => ['nullable', 'string', 'max:60'],
            'calibrated_by' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:300'],
            'certificate' => ['nullable', 'file'],
        ], [
            'calibrated_on.before_or_equal' => 'Record calibrations once they have been done.',
            'every_months.required' => 'Say how often it needs calibrating.',
            'certificate.uploaded' => 'The certificate couldn’t be uploaded; it may be larger than the server allows.',
        ]);

        $certificate = $request->file('certificate');
        if ($certificate !== null) {
            $files->assertAcceptableFor($certificate, 'certificate', 'calibration');
        }

        $me = CurrentUser::get();
        $passed = $data['result'] === 'passed';
        $calibratedOn = Carbon::parse($data['calibrated_on']);

        DB::connection($equipment->getConnectionName())->transaction(function () use ($equipment, $data, $passed, $calibratedOn, $me, $certificate, $files): void {
            $calibration = EquipmentCalibration::create([
                'equipment_id' => $equipment->id,
                'calibrated_on' => $calibratedOn,
                'next_due_on' => $passed ? $calibratedOn->copy()->addMonths((int) $data['every_months']) : $calibratedOn,
                'passed' => $passed,
                'certificate_number' => $data['certificate_number'] ?? null,
                'calibrated_by' => $data['calibrated_by'] ?? null,
                'note' => $data['note'] ?? null,
                'recorded_by_id' => $me->id,
            ]);
            $equipment->update(['calibration_every_months' => (int) $data['every_months']] + ($passed ? [] : ['status' => 'in_repair']));
            if ($certificate !== null) {
                $files->attach($me, 'calibration', (string) $calibration->id, $certificate);
            }
        });

        $message = $passed
            ? "Calibrated {$equipment->label()}. Next due {$calibratedOn->copy()->addMonths((int) $data['every_months'])->format('j M Y')}."
            : "{$equipment->label()} failed calibration and is now marked in repair. Calibrate it again once it is fixed.";

        return redirect()->to(route('equipment.show', $equipment).'#calibration')->with('status', $message);
    }
}
