<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Löscht angekreuzte Einträge oder alle bis zum neuesten, den der Admin gesehen hat. */
trait DeletesSelection
{
    /**
     * @param  Builder<covariant Model>  $entries  was überhaupt gelöscht werden darf
     * @return int Anzahl
     */
    private function deleteSelection(Request $request, Builder $entries): int
    {
        $data = $request->validate([
            'until' => ['nullable', 'integer', 'min:1'],
            'ids' => ['required_without:until', 'array', 'max:'.config('game.social.per_page')],
            'ids.*' => ['integer', 'min:1'],
        ], ['ids.required_without' => 'Wähle zuerst Einträge aus.']);

        return isset($data['until'])
            ? $entries->where('id', '<=', $data['until'])->delete()
            : $entries->whereKey($data['ids'])->delete();
    }
}
