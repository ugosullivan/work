<?php

namespace App\Http\Controllers\Api;

use App\Enums\ShiftStatus;
use App\Http\Controllers\Controller;
use App\Models\Shift;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/shifts/{shift}/confirm?expires=…&signature=…
 *
 * The "Worked as scheduled" button on a shift reminder. The signed URL is the
 * only credential: it works for this one shift, and only to log it as worked
 * as scheduled. A shift you have already logged is left as it is.
 */
class ConfirmShiftController extends Controller
{
    public function __invoke(Shift $shift): JsonResponse
    {
        if ($shift->status === ShiftStatus::Scheduled) {
            $shift->markWorkedAsScheduled();

            return response()->json(['data' => ['status' => 'worked', 'message' => 'Logged as worked as scheduled.']]);
        }

        return response()->json(['data' => ['status' => $shift->status->value, 'message' => 'Already logged. Nothing changed.']]);
    }
}
