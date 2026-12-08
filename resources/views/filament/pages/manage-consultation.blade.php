@use('App\Support\Consultation')
@php
    $sign = fn ($v) => $v === null ? '—' : ($v > 0 ? '+' : '').number_format($v, 2, ',', ' ');
    $colors = [-2 => '#A8432F', -1 => '#D4876A', 0 => '#8A8578', 1 => '#5B8BD0', 2 => '#2F5C9E'];
    $steps = Consultation::SCALES[$scale]['steps'];
    $sortIcon = fn ($c) => $sortBy === $c ? ($sortDir === 'asc' ? '▲' : '▼') : '↕';
@endphp
<x-filament-panels::page>
    <style>
        .sc-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; }
        .sc-tile { background: #fff; border: 1px solid #eee; border-radius: 12px; padding: 14px 16px; }
        .sc-tile b { display: block; font-size: 1.9rem; line-height: 1.1; color: #00204E; font-variant-numeric: tabular-nums; }
        .sc-tile span { color: #6b7280; font-size: .9rem; }
        .sc-table { width: 100%; border-collapse: collapse; font-size: .92rem; }
        .sc-table th { text-align: left; font-weight: 600; color: #6b7280; padding: 8px 10px; border-bottom: 1px solid #eee; white-space: nowrap; }
        .sc-table td { padding: 10px; border-bottom: 1px solid #f3f3f3; vertical-align: middle; }
        .sc-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .sc-wrap { overflow-x: auto; }
        .sc-bar { display: flex; gap: 2px; height: 18px; min-width: 180px; }
        .sc-bar span { display: block; height: 100%; border-radius: 3px; min-width: 0; }
        .sc-bar-empty { height: 18px; min-width: 180px; border-radius: 3px; background: #f3f4f6; }
        .sc-legend { display: flex; flex-wrap: wrap; gap: 6px 14px; font-size: .82rem; color: #4b5563; margin-top: 12px; }
        .sc-sort { all: unset; cursor: pointer; white-space: nowrap; }
        .sc-sort:hover, .sc-sort.is-active { color: #00204E; }
        .sc-sort small { opacity: .6; margin-left: 3px; }
        .sc-sort.is-active small { opacity: 1; }
        .sc-select { border: 1px solid #e5e7eb; border-radius: 8px; padding: 4px 28px 4px 10px; font-size: .9rem; }
        .sc-legend i { display: inline-block; width: 11px; height: 11px; border-radius: 3px; margin-right: 5px; vertical-align: -1px; }
        .sc-comment { padding: 12px 0; border-top: 1px solid #f1f1f1; }
        .sc-comment p { white-space: pre-line; margin: 4px 0 0; }
        .sc-muted { color: #6b7280; font-size: .85rem; }
        /* Téléphone : le nom du projet sur sa propre ligne, au-dessus de la barre et des chiffres. */
        @media (max-width: 640px) {
            .sc-wrap { overflow-x: visible; }
            .sc-table, .sc-table thead, .sc-table tbody { display: block; }
            .sc-table tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; column-gap: 10px; align-items: center; border-bottom: 1px solid #f3f3f3; padding: 10px 0; }
            .sc-table thead tr { padding: 0 0 6px; border-bottom: 1px solid #eee; }
            .sc-table th, .sc-table td { padding: 0; border: 0; }
            .sc-table th { font-size: .8rem; white-space: normal; }
            .sc-c-name { grid-column: 1 / -1; grid-row: 1; margin-bottom: 6px; }
            th.sc-c-name, .sc-c-count, .sc-c-favorable, .sc-c-net { display: none; }
            .sc-bar, .sc-bar-empty { min-width: 0; }
        }
        .sc-closed { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; border-radius: 10px; padding: 10px 14px; }
    </style>

    @unless ($open)
        <div class="sc-closed"><strong>La consultation est close.</strong> Les visiteurs voient « La consultation est terminée ». Les réponses ci-dessous sont conservées.</div>
    @endunless

    <div class="sc-tiles">
        <div class="sc-tile"><b>{{ $totals['participants'] }}</b><span>adresses email saisies</span></div>
        <div class="sc-tile"><b>{{ $totals['voters'] }}</b><span>personnes ont donné au moins un avis</span></div>
        <div class="sc-tile"><b>{{ $totals['complete'] }}</b><span>ont noté tous les projets</span></div>
        <div class="sc-tile"><b>{{ $totals['votes'] }}</b><span>avis au total</span></div>
        <div class="sc-tile"><b>{{ $totals['comments'] }}</b><span>commentaires</span></div>
    </div>

    <x-filament::section>
        <x-slot name="heading">Résultats par projet</x-slot>
        <x-slot name="afterHeader">
            <select wire:model.live="scale" class="fi-select-input sc-select" aria-label="Échelle affichée">
                @foreach (Consultation::SCALES as $key => $s)
                    <option value="{{ $key }}">{{ $key === 'overall' ? 'Général' : $s['short'] }}</option>
                @endforeach
            </select>
        </x-slot>

        <div class="sc-wrap">
            <table class="sc-table">
                <thead>
                    <tr>
                        <th class="sc-c-name">Projet</th>
                        <th class="sc-num sc-c-count">Avis</th>
                        <th class="sc-c-bar">Répartition {{ $scale === 'overall' ? 'de l\'avis général' : '· '.Consultation::SCALES[$scale]['short'] }}</th>
                        @foreach (['average' => 'Moyenne', 'favorable' => 'Favorables', 'net' => 'NPS'] as $col => $label)
                            <th class="sc-num sc-c-{{ $col }}" @if ($col === 'net') title="Nombre de +2 moins nombre de −2 (à la manière d'un NPS)" @endif aria-sort="{{ $sortBy === $col ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none' }}">
                                <button type="button" wire:click="sort('{{ $col }}')" @class(['sc-sort', 'is-active' => $sortBy === $col])>{{ $label }}<small>{{ $sortIcon($col) }}</small></button>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td class="sc-c-name"><strong>{{ $row['project']->position }}. {{ $row['project']->name }}</strong>@unless ($row['project']->is_active)<div class="sc-muted">retiré du vote</div>@endunless</td>
                            <td class="sc-num sc-c-count">{{ $row['count'] }}</td>
                            <td class="sc-c-bar">
                                @if ($row['count'])
                                    <div class="sc-bar" role="img" aria-label="{{ collect($row['distribution'])->map(fn ($n, $v) => ($v > 0 ? '+'.$v : $v).' : '.$n)->join(', ') }}">
                                        @foreach ($row['distribution'] as $v => $n)
                                            @if ($n)
                                                <span style="flex: {{ $n }}; background: {{ $colors[$v] }}" title="{{ $v > 0 ? '+'.$v : $v }} ({{ $steps[$v] }}) : {{ $n }} avis, {{ round(100 * $n / $row['count']) }} %"></span>
                                            @endif
                                        @endforeach
                                    </div>
                                @else
                                    <div class="sc-bar-empty"></div>
                                @endif
                            </td>
                            <td class="sc-num"><strong>{{ $sign($row['average']) }}</strong></td>
                            <td class="sc-num sc-c-favorable">{{ $row['favorable'] === null ? '—' : $row['favorable'].' %' }}</td>
                            <td class="sc-num sc-c-net" @if ($row['net'] !== null) title="{{ $row['distribution'][2] }} × +2, {{ $row['distribution'][-2] }} × −2 : {{ ($row['net'] > 0 ? '+' : '').round(100 * $row['net'] / $row['count']) }} % des avis" @endif>{{ $row['net'] === null ? '—' : ($row['net'] > 0 ? '+' : '').$row['net'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="sc-legend" aria-label="Légende de la répartition">
            @foreach ($steps as $v => $label)
                <span><i style="background: {{ $colors[$v] }}"></i>{{ $v > 0 ? '+'.$v : $v }} {{ in_array($v, [-2, 0, 2]) ? '· '.$label : '' }}</span>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Commentaires</x-slot>
        <x-slot name="afterHeader">
            <select wire:model.live="commentProject" class="fi-select-input sc-select">
                <option value="">Tous les projets</option>
                @foreach ($projects as $p)
                    <option value="{{ $p->id }}">{{ $p->position }}. {{ $p->name }}</option>
                @endforeach
            </select>
        </x-slot>

        @forelse ($comments as $vote)
            <div class="sc-comment">
                <div class="sc-muted">
                    <strong>{{ $vote->project->name }}</strong> · {{ $vote->participant->email }}
                    @if ($vote->overall !== null) · avis {{ $vote->overall > 0 ? '+'.$vote->overall : $vote->overall }} @endif
                    · {{ $vote->updated_at->translatedFormat('j F à H:i') }}
                </div>
                <p>{{ $vote->comment }}</p>
            </div>
        @empty
            <p class="sc-muted">Aucun commentaire pour l'instant.</p>
        @endforelse
        @if ($comments->count() === 100)
            <p class="sc-muted">Seuls les 100 derniers sont affichés : l'export Excel les contient tous.</p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
