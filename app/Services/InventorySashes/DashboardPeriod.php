<?php

namespace App\Services\InventorySashes;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

final class DashboardPeriod
{
    public readonly CarbonImmutable $previous;

    public readonly int $days;

    public function __construct(
        public readonly string $key,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {
        // All intervals are half-open in the same timezone as the workshop records.
        $this->days = $start->diffInDays($end);
        $this->previous = $start->subDays($this->days);
    }

    public static function fromRequest(Request $request): self
    {
        $today = CarbonImmutable::today();
        $data = $request->validate([
            'period' => 'sometimes|in:today,yesterday,week,month,season,custom',
            'from' => 'required_if:period,custom|nullable|date_format:Y-m-d|after_or_equal:1900-01-01|before_or_equal:today',
            'to' => 'required_if:period,custom|nullable|date_format:Y-m-d|after_or_equal:from|before_or_equal:today',
        ]);
        $key = $data['period'] ?? 'week';
        $start = match ($key) {
            'today' => $today,
            'yesterday' => $today->subDay(),
            'month' => $today->startOfMonth(),
            'season' => isset($data['from']) ? CarbonImmutable::parse($data['from']) : $today->startOfYear(),
            'custom' => CarbonImmutable::parse($data['from']),
            default => $today->subDays(6),
        };
        $end = match ($key) {
            'custom' => CarbonImmutable::parse($data['to'])->addDay(),
            'yesterday' => $today,
            default => $today->addDay(),
        };

        return new self($key, $start, $end);
    }

    public function dates(): array
    {
        return ['date_from' => $this->start->toDateString(), 'date_to' => $this->end->subDay()->toDateString()];
    }
}
