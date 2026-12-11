<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shift;
use App\Support\Format;
use App\Support\WorkTotals;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;

/** Read-only data for the iPhone widget (docs/widget/work-widget.js). */
class WidgetController extends Controller
{
    /** GET /api/widget/summary */
    public function summary(): JsonResponse
    {
        $week = WorkTotals::between(now()->startOfWeek(CarbonInterface::MONDAY), now()->endOfWeek(CarbonInterface::SUNDAY))['total'];
        $month = WorkTotals::between(now()->startOfMonth(), now()->endOfMonth())['total'];
        $next = Shift::next();

        return response()->json([
            'data' => [
                'week' => [
                    'actual_minutes' => $week['actual_minutes'],
                    'scheduled_minutes' => $week['scheduled_minutes'],
                    'actual' => Format::hours($week['actual_minutes']),
                    'scheduled' => Format::hours($week['scheduled_minutes']),
                    'days_worked' => $week['days_worked'],
                ],
                'month' => [
                    'name' => now()->format('F'),
                    'gross_pay' => $month['gross_pay'],
                    'deductions' => $month['deductions'],
                    'net_pay' => $month['net_pay'],
                    'net' => Format::money($month['net_pay']),
                ],
                'next_shift' => $next ? [
                    'job' => $next->job->name,
                    'starts_at' => $next->starts_at->toIso8601String(),
                    'ends_at' => $next->ends_at->toIso8601String(),
                    'day' => $next->starts_at->isToday() ? 'Today' : ($next->starts_at->isTomorrow() ? 'Tomorrow' : $next->starts_at->format('D j M')),
                    'range' => $next->scheduledRange(),
                    'hours' => Format::hours($next->scheduled_minutes),
                ] : null,
                'needs_times' => Shift::query()->needsTimes()->count(),
            ],
            'meta' => [
                'admin_url' => url('/admin'),
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }
}
