<?php

namespace App\Game\Combat;

use App\Enums\Perspective;
use App\Enums\ReportType;
use App\Models\Report;
use App\Models\ReportRecipient;
use App\Models\User;
use App\Models\Village;
use Carbon\CarbonImmutable;

class ReportWriter
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, Perspective>  $recipients  Spieler-ID => Sicht
     */
    public function write(ReportType $type, Village $attacker, Village $defender, CarbonImmutable $time, array $data, array $recipients): void
    {
        if ($recipients === []) {
            return;
        }

        $report = Report::forceCreate([
            'world_id' => $defender->world_id,
            'type' => $type,
            'data' => [
                'attacker' => $this->describe($attacker),
                'defender' => $this->describe($defender),
                ...$data,
            ],
            'occurred_at' => $time,
        ]);
        foreach ($recipients as $userId => $perspective) {
            ReportRecipient::forceCreate(['report_id' => $report->id, 'user_id' => $userId, 'perspective' => $perspective]);
        }
    }

    /** @return array<string, mixed> */
    private function describe(Village $village): array
    {
        return [
            'village' => $village->name,
            'village_id' => $village->id,
            'x' => $village->x,
            'y' => $village->y,
            'user' => $village->user_id === null ? null : User::whereKey($village->user_id)->value('name'),
        ];
    }
}
