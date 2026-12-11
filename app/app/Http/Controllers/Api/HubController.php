<?php

namespace App\Http\Controllers\Api;

use App\Enums\ShiftStatus;
use App\Filament\Resources\Shifts\ShiftResource;
use App\Http\Controllers\Controller;
use App\Models\Job;
use App\Models\Shift;
use App\Support\WorkTotals;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Read-only API for the hub (me.ugosullivan.com).
 * Every response has the same shape: { "data": ..., "meta": {...} }.
 */
class HubController extends Controller
{
    /**
     * GET /api/hub/summary: the standard summary every site returns.
     * The hub shows "stats" on its dashboard and "agenda" on its calendar.
     */
    public function summary(): JsonResponse
    {
        return response()->json([
            'data' => [
                'title' => 'Work',
                'stats' => Shift::stats(),
                'agenda' => Shift::agenda(),
            ],
            'meta' => [
                'site' => 'work',
                'admin_url' => ShiftResource::getUrl(),
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /** GET /api/hub/jobs: every job, for the hub's filters. */
    public function jobs(): JsonResponse
    {
        return response()->json([
            'data' => Job::query()->orderBy('name')->get()->map(fn (Job $job) => [
                'id' => $job->id,
                'name' => $job->name,
                'hourly_rate' => $job->hourly_rate,
                'is_active' => $job->is_active,
            ]),
            'meta' => ['currency' => config('site.currency')],
        ]);
    }

    /** GET /api/hub/shifts?from=2026-12-01&to=2026-12-31&job=1&status[]=worked&needs_times=1&per_page=25&page=1 */
    public function shifts(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'job' => ['nullable', 'integer'],
            'status' => ['array'],
            'status.*' => [Rule::enum(ShiftStatus::class)],
            'needs_times' => ['boolean'],
            'per_page' => ['integer', 'min:1', 'max:100'],
        ]);

        $page = Shift::query()->with('job')
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('date', '>=', Carbon::parse($from)->toDateString()))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('date', '<=', Carbon::parse($to)->toDateString()))
            ->when($filters['job'] ?? null, fn ($query, $job) => $query->where('job_id', $job))
            ->when($filters['status'] ?? null, fn ($query, $statuses) => $query->whereIn('status', $statuses))
            ->when($request->boolean('needs_times'), fn ($query) => $query->needsTimes())
            ->orderByDesc('starts_at')
            ->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => collect($page->items())->map(fn (Shift $shift) => [
                'id' => $shift->id,
                'job_id' => $shift->job_id,
                'job' => $shift->job->name,
                'date' => $shift->date->toDateString(),
                'starts_at' => $shift->starts_at->toIso8601String(),
                'ends_at' => $shift->ends_at->toIso8601String(),
                'scheduled' => $shift->scheduledRange(),
                'scheduled_minutes' => $shift->scheduled_minutes,
                'actual' => $shift->actualRange(),
                'actual_minutes' => $shift->actual_minutes,
                'difference_minutes' => $shift->differenceMinutes(),
                'status' => $shift->status->value,
                'needs_times' => $shift->needsTimes(),
                'scheduled_pay' => $shift->scheduledPay(),
                'actual_pay' => $shift->actualPay(),
                'location' => $shift->location,
                'log_url' => ShiftResource::getUrl('log', ['record' => $shift]),
            ]),
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'currency' => config('site.currency'),
            ],
        ]);
    }

    /** GET /api/hub/totals?from=2026-12-01&to=2026-12-31&job=1 (defaults to this month) */
    public function totals(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'job' => ['nullable', 'integer'],
        ]);

        $totals = WorkTotals::between(
            isset($filters['from']) ? Carbon::parse($filters['from']) : now()->startOfMonth(),
            isset($filters['to']) ? Carbon::parse($filters['to']) : now()->endOfMonth(),
            $filters['job'] ?? null,
        );

        return response()->json([
            'data' => ['rows' => $totals['rows'], 'total' => $totals['total']],
            'meta' => [
                'from' => $totals['from'],
                'to' => $totals['to'],
                'currency' => config('site.currency'),
            ],
        ]);
    }
}
