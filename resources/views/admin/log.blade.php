@php($deletable = auth()->user()->role === App\Enums\UserRole::Admin)
<x-layout title="Protokoll" script="select">
    @include('admin.nav')
    <section class="card">
        @if ($actions->isEmpty())
            <p>Noch keine Einträge.</p>
        @elseif ($deletable)
            <x-selection :action="route('admin.log.destroy')" :newest="$newest" :more="$actions->hasPages()" hint="Löscht das ganze Protokoll, auch die Einträge auf den anderen Seiten.">
                <ul class="items">@foreach ($actions as $action) @include('admin.action-item', ['pick' => true]) @endforeach</ul>
                <x-pager :pages="$actions" back="Neuere" next="Ältere" />
            </x-selection>
        @else
            <ul class="items">@foreach ($actions as $action) @include('admin.action-item') @endforeach</ul>
            <x-pager :pages="$actions" back="Neuere" next="Ältere" />
        @endif
    </section>
</x-layout>
