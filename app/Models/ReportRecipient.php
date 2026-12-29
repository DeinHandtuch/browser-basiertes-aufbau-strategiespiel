<?php

namespace App\Models;

use App\Enums\Perspective;
use App\Enums\ReportType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Das Exemplar eines Berichts für einen Spieler.
 *
 * @property int $id
 * @property int $user_id
 * @property Perspective $perspective
 * @property CarbonImmutable|null $read_at
 * @property Report $report
 */
class ReportRecipient extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['perspective' => Perspective::class, 'read_at' => 'immutable_datetime', 'deleted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Report, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    /**
     * Der Inhalt, soweit dieser Spieler ihn kennen darf.
     *
     * @return array<string, mixed>
     */
    public function visible(): array
    {
        $data = $this->report->data;

        // Kam niemand zurück, weiß der Angreifer nichts über die Verteidigung.
        if ($this->report->type === ReportType::Attack && $this->perspective === Perspective::Attacker && ! $data['survivors']) {
            unset($data['defenders'], $data['defenders_lost'], $data['wall']);
        }
        // Was Späher berichten, geht nur den Angreifer etwas an.
        if ($this->perspective === Perspective::Defender) {
            unset($data['scouted']);
        }
        // Der Ausspionierte erfährt nur, wen er erwischt hat.
        if ($this->report->type === ReportType::Spy && $this->perspective === Perspective::Defender) {
            unset($data['sent'], $data['found']);
        }

        return $data;
    }

    public function title(): string
    {
        $data = $this->report->data;
        $attacker = $this->perspective === Perspective::Attacker;
        $from = $data['attacker']['village'];
        $to = $data['defender']['village'];

        return match ($this->report->type) {
            ReportType::Attack => match (true) {
                $data['conquered'] && $attacker => "{$to} erobert",
                $data['conquered'] => "{$to} wurde erobert",
                $attacker => "Angriff auf {$to}: ".($data['won'] ? 'gewonnen' : 'verloren'),
                default => "Angriff von {$from}: ".($data['won'] ? 'verloren' : 'abgewehrt'),
            },
            ReportType::Spy => match (true) {
                ! $attacker => "Späher aus {$from} entdeckt",
                $data['found'] === null => "Spionage in {$to} gescheitert",
                default => "Spionage in {$to}",
            },
            ReportType::Support => "Unterstützung in {$to} angegriffen",
        };
    }

    /** Ging es für den Empfänger gut aus? Null, wenn es weder gut noch schlecht ist. */
    public function good(): ?bool
    {
        $data = $this->report->data;
        $attacker = $this->perspective === Perspective::Attacker;

        return match ($this->report->type) {
            ReportType::Attack => $data['won'] === $attacker,
            ReportType::Spy => $attacker ? $data['found'] !== null : true,
            ReportType::Support => null,
        };
    }
}
