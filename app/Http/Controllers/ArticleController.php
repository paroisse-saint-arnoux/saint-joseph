<?php

namespace App\Http\Controllers;

use App\Enums\Category;
use App\Models\Article;
use Illuminate\Http\Request;

class ArticleController extends Controller
{
    private const PER_PAGE = 9;

    public function index(Request $request, ?Category $category = null)
    {
        $articles = Article::published()
            ->when($category, fn ($q) => $q->where('category', $category))
            ->ordered()
            ->simplePaginate(self::PER_PAGE);

        // Défilement infini : le JS demande la page suivante et n'insère que les cartes.
        if ($request->ajax()) {
            return response()->json([
                'html' => view('articles.partials.cards', ['articles' => $articles])->render(),
                'next' => $articles->nextPageUrl(),
            ]);
        }

        // Filtres : seulement les catégories qui ont des articles publiés (plus celle affichée, même vide).
        $used = Article::published()->distinct()->pluck('category');

        return view('articles.index', [
            'articles' => $articles,
            'category' => $category,
            'categories' => array_values(array_filter(Category::cases(), fn (Category $c) => $c === $category || $used->contains($c))),
        ]);
    }

    public function show(Request $request, Category $category, string $slug)
    {
        $article = Article::firstWhere('slug', $slug);

        $isPreview = $article && ! $article->isPubliclyVisible();

        // Article inexistant, ou brouillon sans le jeton de prévisualisation (ni connexion à l'admin) :
        // vers la liste de la catégorie, avec un message (on ne dit pas si l'article existe).
        if (! $article || ($isPreview && ! auth()->user()?->canEditContent() && ! hash_equals($article->preview_token, (string) $request->query('apercu')))) {
            return redirect()->route('articles.category', $category)->with('not_found', true);
        }

        // La catégorie a changé : on redirige vers la bonne URL.
        if ($article->category !== $category) {
            return redirect()->to($isPreview ? $article->previewUrl() : $article->url(), 301);
        }

        return view('articles.show', [
            'article' => $article,
            'isPreview' => $isPreview,
            'related' => Article::published()
                ->where('category', $article->category)
                ->whereKeyNot($article->id)
                ->ordered()
                ->limit(3)
                ->get(),
        ]);
    }
}
