{{--
    Zeichnung eines Gebäudes, Mitte am Boden bei 0,0. Braucht $building und
    $stage (1 bis 3): Je weiter ausgebaut, desto mehr ist zu sehen.
--}}
@use(App\Enums\Building)
<ellipse cx="0" cy="-8" rx="62" ry="24" fill="#8fa06a" opacity=".55"/>
@switch($building)
    @case(Building::Headquarters)
        @if ($stage >= 2) <x-iso x="-38" y="-8" a="24" b="34" h="24" r="16" look="plaster" /> @endif
        <x-iso x="-6" y="6" a="34" b="54" h="34" r="26" look="plaster" :door=".42" :windows="[.12, .74]" />
        @if ($stage >= 3) <x-iso x="26" y="-8" a="16" b="16" h="66" r="20" look="plaster" :windows="[.3]" /> @endif
        <path d="M-23-66v-22" stroke="#4a3322" stroke-width="3"/><path d="M-22-88l20 6-20 7z" fill="#d9a92f"/>
        @break
    @case(Building::Woodcutter)
        @foreach ($stage >= 3 ? [[-48, -24], [-34, -34], [44, -30], [54, -18]] : [[-48, -24], [48, -26]] as [$x, $y])
            <path d="M{{ $x }} {{ $y }}v10" stroke="#5f4327" stroke-width="5"/><path d="M{{ $x }} {{ $y - 40 }}l14 40h-28z" fill="#3f6b45"/>
        @endforeach
        <x-iso x="-8" y="0" a="26" b="34" h="20" r="17" look="timber" :door=".4" />
        @foreach ($stage >= 2 ? [[30, 4], [42, 4], [36, -6]] : [[34, 2]] as [$x, $y])
            <path d="M{{ $x }} {{ $y }}l-14 7" stroke="#7a5430" stroke-width="11" stroke-linecap="round"/><circle cx="{{ $x - 14 }}" cy="{{ $y + 7 }}" r="4.5" fill="#e2bd87"/>
        @endforeach
        @break
    @case(Building::ClayPit)
        <ellipse cx="6" cy="-8" rx="50" ry="21" fill="#a8603a"/><ellipse cx="8" cy="-5" rx="38" ry="14" fill="#8a4729"/><ellipse cx="10" cy="-2" rx="24" ry="8" fill="#6f3620"/>
        <x-iso x="-32" y="-14" a="20" b="26" h="16" r="14" look="straw" :door=".35" />
        @if ($stage >= 2) <path d="M26 2l12-16 14 16z" fill="#c67a4e"/> @endif
        @if ($stage >= 3) <path d="M14-10v-42l26 10" fill="none" stroke="#5f4327" stroke-width="4"/><path d="M40-42v18" stroke="#3b2c1d" stroke-width="2"/><path d="M34-24h12l-2 9h-8z" fill="#4a3322"/> @endif
        @break
    @case(Building::IronMine)
        <path d="M-58 0l22-46 16 12 18-36 26 34 12-10 22 46z" fill="#8b9089"/><path d="M-2-70l26 34 12-10 22 46H10z" fill="#6d736d"/>
        <path d="M-20 2v-20q14-18 28 0V2z" fill="#26241f"/><path d="M-22 2v-22h32V2" fill="none" stroke="#6b4a2b" stroke-width="5"/>
        @if ($stage >= 2) <path d="M4 8h38" stroke="#5f4327" stroke-width="3"/><path d="M20-8h22l-4 12H24z" fill="#5b4631"/><path d="M22-8l5-7 6 3 6-3 3 7z" fill="#7a93a5"/> @endif
        @if ($stage >= 3) <x-iso x="-44" y="6" a="16" b="22" h="16" r="12" look="timber" :door=".3" /> @endif
        @break
    @case(Building::Storage)
        @if ($stage >= 2) <x-iso x="18" y="-14" a="26" b="34" h="24" r="17" look="timber" /> @endif
        <x-iso x="-18" y="4" a="32" b="46" h="28" r="20" look="timber" :door=".4" />
        <x-iso x="42" y="8" a="10" b="10" h="10" r="0" look="straw" />
        @if ($stage >= 3) <x-iso x="54" y="0" a="10" b="10" h="10" r="0" look="straw" /><x-iso x="48" y="-6" a="10" b="10" h="10" r="0" look="straw" /> @endif
        @break
    @case(Building::Farm)
        <path d="M-60-12l40-20 24 12-40 20z" fill="#d9b84f"/><path d="M-50-7l40-20M-40-2l40-20" stroke="#b8942f" stroke-width="3"/>
        @if ($stage >= 3) <path d="M4-34l30-15 24 12-30 15z" fill="#a9b84f"/><path d="M16-28l30-15" stroke="#82923a" stroke-width="3"/> @endif
        <x-iso x="6" y="6" a="28" b="42" h="20" r="20" look="straw" :door=".4" :windows="[.12]" />
        @if ($stage >= 2) <path d="M-34 6v-18q9-12 18 0V6z" fill="#cfcabb"/><path d="M-37-11q12-22 24 0z" fill="#a34722"/> @endif
        @break
    @case(Building::Hideout)
        <path d="M-52 4q14-46 52-44t52 44z" fill="#7f9f5a"/><path d="M0-40q38 0 52 44H16z" fill="#6d8a4c"/>
        <path d="M-16 4v-18q14-12 28 0V4z" fill="#2c241a"/><path d="M-18 4v-20h32V4" fill="none" stroke="#6b4a2b" stroke-width="4"/>
        @if ($stage >= 2) <circle cx="-38" cy="-6" r="12" fill="#4f7a48"/><circle cx="-28" cy="0" r="8" fill="#5f8c56"/> @endif
        @if ($stage >= 3) <circle cx="38" cy="-8" r="13" fill="#4f7a48"/><circle cx="28" cy="0" r="9" fill="#5f8c56"/> @endif
        @break
    @case(Building::Barracks)
        @if ($stage >= 2) <x-iso x="-26" y="-12" a="24" b="40" h="22" r="14" look="stone" /> @endif
        <x-iso x="-14" y="6" a="28" b="58" h="26" r="18" look="stone" :door=".4" :windows="[.12, .72]" />
        <circle cx="-28" cy="-16" r="7" fill="#a34722"/><circle cx="-28" cy="-16" r="2.5" fill="#f3cf62"/>
        @if ($stage >= 3) <path d="M34 6v-24M27-12h14" stroke="#5f4327" stroke-width="4"/><circle cx="34" cy="-21" r="5" fill="#d8b27c"/><path d="M52 0v-34" stroke="#4a3322" stroke-width="3"/><path d="M53-34l-18 6 18 6z" fill="#a11d1d"/> @endif
        @break
    @case(Building::Market)
        @foreach ($stage >= 3 ? [[-34, -16, '#3c5f7d'], [28, -18, '#5c8450'], [-10, 4, '#a34722']] : ($stage === 2 ? [[24, -16, '#5c8450'], [-18, 2, '#a34722']] : [[-6, 0, '#a34722']]) as [$x, $y, $color])
            <path d="M{{ $x - 22 }} {{ $y }}v-34M{{ $x + 22 }} {{ $y }}v-34" stroke="#5f4327" stroke-width="4"/>
            <path d="M{{ $x - 24 }} {{ $y - 14 }}h48v14h-48z" fill="#b98d5c"/>
            <circle cx="{{ $x - 12 }}" cy="{{ $y - 17 }}" r="5" fill="#c0392b"/><circle cx="{{ $x }}" cy="{{ $y - 17 }}" r="5" fill="#d9a92f"/><circle cx="{{ $x + 12 }}" cy="{{ $y - 17 }}" r="5" fill="#6f9a45"/>
            <path d="M{{ $x - 22 }} {{ $y - 52 }}h44l8 20h-60z" fill="{{ $color }}"/>
            <path d="M{{ $x - 11 }} {{ $y - 52 }}h11v20h-15zM{{ $x + 11 }} {{ $y - 52 }}h11l8 20h-15z" fill="#fbf3df"/>
        @endforeach
        @break
    @case(Building::Stable)
        <x-iso x="-16" y="0" a="28" b="{{ $stage >= 2 ? 60 : 44 }}" h="22" r="19" look="timber" :door=".2" :windows="$stage >= 2 ? [.5, .74] : [.62]" />
        <path d="M-50 10h{{ $stage >= 3 ? 96 : 60 }}M-50 2h{{ $stage >= 3 ? 96 : 60 }}" stroke="#7a5430" stroke-width="3"/>
        @foreach ($stage >= 3 ? [-48, -28, -8, 12, 32, 44] : [-48, -28, -8, 8] as $x) <path d="M{{ $x }}-3v17" stroke="#5f4327" stroke-width="4"/> @endforeach
        @if ($stage >= 3) <path d="M36-24q10-12 18-4l4 8-8 2v14h-16z" fill="#6b4a2b"/> @else <ellipse cx="44" cy="0" rx="13" ry="8" fill="#dcb963"/> @endif
        @break
    @case(Building::Workshop)
        <x-iso x="-14" y="0" a="30" b="44" h="24" r="17" look="stone" :door=".35" />
        <path d="M-24-34v-26h9v24z" fill="#7d7768"/>
        @if ($stage >= 2) <circle cx="-22" cy="-68" r="6" fill="#d9d9d2" opacity=".8"/><circle cx="-14" cy="-78" r="8" fill="#d9d9d2" opacity=".6"/> @endif
        <circle cx="38" cy="0" r="11" fill="none" stroke="#5f4327" stroke-width="4"/><path d="M38-11V11M27 0h22" stroke="#5f4327" stroke-width="3"/>
        @if ($stage >= 3) <path d="M-50 6h46" stroke="#7a5430" stroke-width="9" stroke-linecap="round"/><path d="M-56 0h10v12h-10z" fill="#5b6468"/> @endif
        @break
    @case(Building::Residence)
        <x-iso x="-10" y="4" a="32" b="50" h="36" r="22" look="noble" :door=".42" :windows="[.12, .74]" />
        <x-iso x="-42" y="0" a="14" b="14" h="58" r="20" look="noble" :windows="[.3]" />
        @if ($stage >= 2) <x-iso x="42" y="-4" a="14" b="14" h="58" r="20" look="noble" :windows="[.3]" /> @endif
        @if ($stage >= 3) <path d="M-49-81v-16M35-85v-16" stroke="#4a3322" stroke-width="2.5"/><path d="M-48-97l15 5-15 5zM36-101l15 5-15 5z" fill="#d9a92f"/> @endif
        @break
    @case(Building::Wall)
        <path d="M-58 4v-34h116v34z" fill="#aba693"/><path d="M-58-30h116v-8h-12v-6h-12v6h-12v-6H10v6H-2v-6h-12v6h-12v-6h-12v6h-20z" fill="#cfcabb"/>
        <path d="M-32 6v-54h16V6zM16 6v-54h16V6z" fill="#bdb8a7"/><path d="M-36-46h24l-12-{{ 10 + $stage * 6 }}zM12-46h24l-12-{{ 10 + $stage * 6 }}z" fill="#56696f"/>
        <path d="M-16 6v-22q16-18 32 0V6z" fill="#5f4327"/><path d="M0-25V6M-8-22V6M8-22V6" stroke="#3b2c1d" stroke-width="2"/>
        @break
@endswitch
