<?php

namespace App\Http\Controllers\Painel;

use App\Domains\Scheduling\SchedulingSettings;
use App\Http\Controllers\Controller;
use App\Models\TimeBlock;
use App\Models\WorkingHour;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Horários, bloqueios e política (escopo T2 e T6).
 */
final class AvailabilityController extends Controller
{
    public function __construct(private readonly CurrentTenant $current) {}

    public function index(): Response
    {
        $tenant = $this->current->getOrFail();
        $today = CarbonImmutable::now($tenant->timezone)->toDateString();

        $hours = WorkingHour::query()
            ->whereNull('staff_id')
            ->where('is_active', true)
            ->orderBy('weekday')
            ->orderBy('start_time')
            ->get();

        $week = [];

        foreach ([1, 2, 3, 4, 5, 6, 0] as $weekday) {
            $week[] = [
                'weekday' => $weekday,
                'label' => ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'][$weekday],
                'intervals' => $hours->where('weekday', $weekday)->map(fn (WorkingHour $h): array => [
                    'start' => substr($h->start_time, 0, 5),
                    'end' => substr($h->end_time, 0, 5),
                ])->values()->all(),
            ];
        }

        return Inertia::render('Painel/Availability/Index', [
            'week' => $week,
            'blocks' => TimeBlock::query()
                ->whereDate('date', '>=', $today)
                ->orderBy('date')
                ->orderBy('start_time')
                ->get()
                ->map(fn (TimeBlock $b): array => [
                    'id' => $b->id,
                    'date' => $b->date->format('d/m/Y'),
                    'weekday' => $b->date->translatedFormat('D'),
                    'start' => $b->start_time !== null ? substr($b->start_time, 0, 5) : null,
                    'end' => $b->end_time !== null ? substr($b->end_time, 0, 5) : null,
                    'reason' => $b->reason,
                ])
                ->all(),
            'settings' => SchedulingSettings::for($tenant)->toArray(),
            'timezone' => $tenant->timezone,
        ]);
    }

    /** Substitui a grade semanal inteira. */
    public function updateHours(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'week' => ['present', 'array'],
            'week.*.weekday' => ['required', 'integer', 'between:0,6'],
            'week.*.intervals' => ['present', 'array', 'max:6'],
            'week.*.intervals.*.start' => ['required', 'date_format:H:i'],
            'week.*.intervals.*.end' => ['required', 'date_format:H:i'],
        ]);

        $rows = [];

        foreach ($data['week'] as $i => $day) {
            // Ordena por início mantendo o índice original: o erro aponta
            // para a faixa na posição em que ela aparece na tela.
            $intervals = $day['intervals'];
            uasort($intervals, fn (array $a, array $b): int => strcmp($a['start'], $b['start']));

            $previous = null;

            foreach ($intervals as $j => $interval) {
                if ($interval['end'] <= $interval['start']) {
                    throw ValidationException::withMessages([
                        "week.$i.intervals.$j.end" => 'O fim precisa ser depois do início.',
                    ]);
                }

                if ($previous !== null && $interval['start'] < $previous['end']) {
                    throw ValidationException::withMessages([
                        "week.$i.intervals.$j.start" => 'As faixas do mesmo dia não podem se sobrepor.',
                    ]);
                }

                $previous = $interval;
                $rows[] = ['weekday' => (int) $day['weekday'], 'start_time' => $interval['start'], 'end_time' => $interval['end']];
            }
        }

        DB::transaction(function () use ($rows): void {
            WorkingHour::query()->whereNull('staff_id')->delete();

            foreach ($rows as $row) {
                WorkingHour::query()->create($row);
            }
        });

        return back()->with('success', 'Horários salvos.');
    }

    public function storeBlock(Request $request): RedirectResponse
    {
        $tz = $this->current->getOrFail()->timezone;

        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.CarbonImmutable::now($tz)->toDateString()],
            'full_day' => ['boolean'],
            'start' => ['nullable', Rule::requiredIf(! $request->boolean('full_day')), 'date_format:H:i'],
            'end' => ['nullable', Rule::requiredIf(! $request->boolean('full_day')), 'date_format:H:i', 'after:start'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'date.after_or_equal' => 'Escolha hoje ou uma data futura.',
            'end.after' => 'O fim precisa ser depois do início.',
        ]);

        $fullDay = (bool) ($data['full_day'] ?? false);

        TimeBlock::query()->create([
            'date' => $data['date'],
            'start_time' => $fullDay ? null : $data['start'],
            'end_time' => $fullDay ? null : $data['end'],
            'reason' => $data['reason'] ?? null,
        ]);

        return back()->with('success', 'Bloqueio adicionado.');
    }

    public function destroyBlock(TimeBlock $block): RedirectResponse
    {
        $block->delete();

        return back()->with('success', 'Bloqueio removido.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate(SchedulingSettings::RULES);

        SchedulingSettings::save($this->current->getOrFail(), $data);

        return back()->with('success', 'Configurações salvas.');
    }
}
