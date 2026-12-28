{{-- Landschaft der Startseite. Himmel und Hügel färbt das Stylesheet, nachts leuchten Mond und Sterne. --}}
@use(App\Enums\Building)
<svg class="hero-art" viewBox="0 0 1200 330" preserveAspectRatio="xMidYMax slice" aria-hidden="true">
    <g class="stars">@foreach ([[90, 40], [210, 90], [330, 30], [470, 70], [610, 25], [720, 95], [860, 45], [1110, 80], [1160, 25], [150, 130], [560, 120]] as [$x, $y])<circle cx="{{ $x }}" cy="{{ $y }}" r="2.500"/>@endforeach</g>
    <circle class="sun" cx="985" cy="75" r="38"/>
    <path class="hill-far" d="M0 190l130-70 110 60 150-100 170 110 140-70 160 80 130-60 210 90v100H0z"/>
    <path class="hill-mid" d="M0 235q180-80 380-30t420-20 400 20v125H0z"/>
    <path class="hill-near" d="M0 275q300-60 620-30t580-10v95H0z"/>
    <path class="road" d="M560 330q10-40 70-52t40-30l14 2q18 26-38 36t-34 44z"/>
    @foreach ([[40, 268], [85, 285], [150, 262], [1010, 262], [1060, 284], [1120, 262], [1165, 288], [925, 306], [215, 306]] as [$x, $y])
        <path d="M{{ $x }} {{ $y }}v14" stroke="#5f4327" stroke-width="7"/><path class="tree" d="M{{ $x }} {{ $y - 58 }}l20 60h-40z"/>
    @endforeach
    @foreach ([[Building::Farm, 285, 272, 1.1], [Building::Woodcutter, 415, 250, 1], [Building::Residence, 690, 250, 1.25], [Building::Market, 835, 280, 1], [Building::Headquarters, 545, 290, 1.2], [Building::Barracks, 955, 258, 1]] as [$building, $x, $y, $scale])
        <g transform="translate({{ $x }} {{ $y }}) scale({{ $scale }})">@include('village.art', ['stage' => 3])</g>
    @endforeach
</svg>
