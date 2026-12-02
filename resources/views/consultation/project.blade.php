@extends('consultation.layout', ['title' => 'Projet '.($index + 1)])

@section('nav')
    <nav class="cs-nav" aria-label="Les projets">
        <span class="cs-nav-label">Projet {{ $index + 1 }} sur {{ $projects->count() }}</span>
        <ol class="cs-nav-list">
            @foreach ($projects as $i => $p)
                <li>
                    <a href="{{ route('consultation.project', $p) }}"
                       @class(['cs-nav-item', 'is-current' => $p->is($project), 'is-done' => in_array($p->id, $voted)])
                       @if ($p->is($project)) aria-current="page" @endif
                       aria-label="Projet {{ $i + 1 }}{{ in_array($p->id, $voted) ? ' (avis donné)' : '' }}">{{ $i + 1 }}</a>
                </li>
            @endforeach
        </ol>
    </nav>
@endsection

@section('content')
    <article class="cs-project">
        <figure class="cs-model">
            @if ($project->modelPhotoUrl())
                <img src="{{ $project->modelPhotoUrl() }}" alt="Maquette du projet {{ $index + 1 }}">
            @else
                <div class="cs-model-placeholder">Maquette n°&nbsp;{{ $index + 1 }}</div>
            @endif
        </figure>

        <h1 class="cs-title">Projet {{ $index + 1 }}@if ($project->agency) - {{ $project->agency }}@endif</h1>

        @if ($project->details_url)
            <p class="cs-details-link">
                <a href="{{ $project->details_url }}" target="_blank" rel="noopener">Voir le projet en détail<span class="visually-hidden"> (nouvel onglet)</span> ↗</a>
            </p>
        @endif


        <form method="POST" action="{{ route('consultation.save', $project) }}" class="cs-vote" data-vote>
            @csrf
            @include('consultation.partials.scale', ['name' => 'overall', 'value' => $vote?->overall])

            <div class="cs-details" data-details @if ($vote?->overall === null) hidden @endif>
                <p class="cs-details-intro">Merci&nbsp;! Pour aller plus loin&nbsp;:</p>
                @include('consultation.partials.scale', ['name' => 'aesthetic', 'value' => $vote?->aesthetic])
                @include('consultation.partials.scale', ['name' => 'spiritual', 'value' => $vote?->spiritual])
                @include('consultation.partials.scale', ['name' => 'convivial', 'value' => $vote?->convivial])

                <label for="cs-comment" class="cs-scale-title">Un commentaire&nbsp;? <span class="cs-optional">(facultatif)</span></label>
                <textarea id="cs-comment" name="comment" rows="4" maxlength="5000" class="cs-input"
                          placeholder="Ce qui vous plaît, ce qui vous gêne…">{{ $vote?->comment }}</textarea>
            </div>

            <p class="cs-status" data-status role="status" aria-live="polite">@if (session('saved'))Réponse enregistrée ✓@endif</p>

            <noscript>
                <button type="submit" class="cs-btn cs-btn-primary">Enregistrer ma réponse</button>
            </noscript>
        </form>

        <div class="cs-pager">
            @if ($previous)
                <a href="{{ route('consultation.project', $previous) }}" class="cs-btn cs-btn-ghost">← Précédent</a>
            @else
                <span></span>
            @endif
            @if ($next)
                <a href="{{ route('consultation.project', $next) }}" class="cs-btn cs-btn-primary">Suivant →</a>
            @else
                <a href="{{ route('consultation.thanks') }}" class="cs-btn cs-btn-primary">Terminer</a>
            @endif
        </div>
    </article>

    @include('consultation.partials.identity')
@endsection
