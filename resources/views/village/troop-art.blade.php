{{-- Eine Figur je Truppenart, Füße bei 0,0. Braucht $unit. --}}
@use(App\Enums\Unit)
<ellipse cx="0" cy="0" rx="20" ry="6" fill="#a98f5c" opacity=".6"/>
@if (in_array($unit, [Unit::Rider, Unit::Scout], true))
    <path d="M-15 0v-14M-8 0v-14M9 0v-14M15 0v-14" stroke="#4f3520" stroke-width="4"/>
    <path d="M-19-14q0-13 14-12h14l8-14 9 5 2 7-8 1-3 13z" fill="#7a5230"/>
    <path d="M-6-26h11v-14H-6z" fill="{{ $unit === Unit::Rider ? '#3c5f7d' : '#5c8450' }}"/><circle cx="0" cy="-46" r="6.5" fill="#e6bb91"/>
    @if ($unit === Unit::Rider) <path d="M-7-47q7-11 14 0z" fill="#6b7780"/><path d="M8-20l14-38" stroke="#4a3322" stroke-width="3"/><path d="M19-56l6-10 1 12z" fill="#9aa6ad"/> @else <path d="M-8-46q8-13 16 0z" fill="#3f6b45"/> @endif
@elseif ($unit === Unit::Ram)
    <path d="M-22-6h44v-6h-44z" fill="#5f4327"/><path d="M-18-34L0-48l18 14v5h-36z" fill="#8a4a2c"/><path d="M-15-30v20M15-30v20" stroke="#5f4327" stroke-width="4"/>
    <path d="M-22-21h42" stroke="#8f6539" stroke-width="8" stroke-linecap="round"/><path d="M18-27h9v12h-9z" fill="#6b7780"/>
    <circle cx="-13" cy="-4" r="6" fill="#4a3322"/><circle cx="13" cy="-4" r="6" fill="#4a3322"/>
@else
    <path d="M-5 0v-14M5 0v-14" stroke="#4a3322" stroke-width="5"/>
    <path d="M-10-12l3-24H7l3 24z" fill="{{ ['spearman' => '#5c8450', 'axeman' => '#a34722', 'shieldbearer' => '#3c5f7d', 'governor' => '#7a3f78'][$unit->value] }}"/>
    <circle cx="0" cy="-43" r="7.5" fill="#e6bb91"/>
    @switch($unit)
        @case(Unit::Spearman) <path d="M-8-44q8-13 16 0z" fill="#8b9089"/><path d="M14 0v-58" stroke="#5f4327" stroke-width="3"/><path d="M10-56l4-12 4 12z" fill="#9aa6ad"/> @break
        @case(Unit::Axeman) <path d="M-8-44q8-13 16 0z" fill="#6b4a2b"/><path d="M12-8l6-36" stroke="#5f4327" stroke-width="3.5"/><path d="M15-46q12-4 13 8l-14 3z" fill="#9aa6ad"/> @break
        @case(Unit::Shieldbearer) <path d="M-8-43q8-16 16 0z" fill="#6b7780"/><path d="M-4-32h20v14q-2 10-10 13-8-3-10-13z" fill="#d9a92f"/><path d="M6-32v27M-4-21h20" stroke="#8a5a1c" stroke-width="2.5"/> @break
        @case(Unit::Governor) <path d="M-9-47l2-10 4 5 3-7 3 7 4-5 2 10z" fill="#d9a92f"/><path d="M-10-12l-5 5v-22l8-7z" fill="#c9b7d6"/><path d="M14 0v-44" stroke="#8a5a1c" stroke-width="3"/><circle cx="14" cy="-46" r="4" fill="#d9a92f"/> @break
    @endswitch
@endif
