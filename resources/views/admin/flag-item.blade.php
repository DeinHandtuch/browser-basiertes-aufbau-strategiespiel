@use(App\Enums\FlagStatus)
@use(App\Support\Format)
<li>
    <div>
        <a href="{{ route('admin.player', $flag->user_a_id) }}">{{ $flag->userA->name }}</a> und <a href="{{ route('admin.player', $flag->user_b_id) }}">{{ $flag->userB->name }}</a>
        <small>{{ $flag->score }} Punkte · {{ $flag->status->label() }}</small>
        <ul>
            <li>{{ $flag->evidence['days'] }} {{ $flag->evidence['days'] === 1 ? 'Tag' : 'Tage' }} am selben Anschluss, davon {{ $flag->evidence['browser_days'] }} mit gleichem Browser</li>
            <li>Lieferungen: {{ Format::number($flag->evidence['from_a']) }} von {{ $flag->userA->name }}, {{ Format::number($flag->evidence['from_b']) }} von {{ $flag->userB->name }}</li>
        </ul>
    </div>
    <div class="inline">
        @foreach ([FlagStatus::Harmless, FlagStatus::Confirmed, FlagStatus::Open] as $status)
            @if ($status !== $flag->status)
                <form method="post" action="{{ route('admin.flags.decide', $flag->id) }}">@csrf<input type="hidden" name="status" value="{{ $status->value }}"><button class="button secondary" type="submit">{{ $status === FlagStatus::Open ? 'Wieder öffnen' : $status->label() }}</button></form>
            @endif
        @endforeach
    </div>
</li>
