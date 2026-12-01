<?php

namespace Tests\Feature;

use App\Enums\Category;
use App\Models\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticlePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_article_is_visible_and_listed(): void
    {
        $article = Article::factory()->create(['title' => 'Premier article']);

        $this->get($article->url())->assertOk()->assertSee('Premier article')->assertDontSee('noindex');
        $this->get('/le-projet')->assertOk()->assertSee('Premier article');
        $this->get('/le-projet/projet')->assertOk()->assertSee('Premier article');
        $this->get('/le-projet/budget')->assertOk()->assertDontSee('Premier article');
    }

    public function test_draft_is_only_reachable_with_preview_token(): void
    {
        $draft = Article::factory()->draft()->create(['title' => 'Brouillon secret']);

        $this->get($draft->url())->assertRedirect('/le-projet/projet');
        $this->get($draft->url().'?apercu=mauvais')->assertRedirect('/le-projet/projet');
        $this->get($draft->previewUrl())->assertOk()->assertSee('Brouillon secret')->assertSee('noindex');
        $this->get('/le-projet')->assertDontSee('Brouillon secret');
        $this->get('/sitemap.xml')->assertOk()->assertDontSee($draft->slug);
    }

    public function test_logged_in_editor_can_see_drafts(): void
    {
        $draft = Article::factory()->draft()->create();

        $this->actingAs(User::factory()->editor()->create())->get($draft->url())->assertOk();
    }

    public function test_scheduled_article_is_hidden_until_its_date(): void
    {
        $article = Article::factory()->create(['published_at' => now()->addDay()]);

        $this->get($article->url())->assertRedirect('/le-projet/projet');
    }

    public function test_unknown_article_redirects_to_its_category_with_a_message(): void
    {
        $this->get('/le-projet/architecture/projet-5-apaw')
            ->assertRedirect('/le-projet/architecture')
            ->assertSessionHas('not_found');
        $this->followingRedirects()->get('/le-projet/architecture/projet-5-apaw')
            ->assertOk()->assertSee("La page que vous cherchez n'a pas été trouvée.", false);

        $this->get('/le-projet/architecture')->assertOk()->assertDontSee('pas été trouvée');
    }

    public function test_unknown_category_redirects_to_the_article_list(): void
    {
        $this->get('/le-projet/architectur')->assertRedirect('/le-projet')->assertSessionHas('not_found');
        $this->get('/le-projet/inconnue/un-article')->assertRedirect('/le-projet');
        $this->get('/le-projet/budget/un-article/en-trop')->assertRedirect('/le-projet/budget');
    }

    public function test_wrong_category_redirects_to_canonical_url(): void
    {
        $article = Article::factory()->create(['category' => Category::Budget]);

        $this->get('/le-projet/equipe/'.$article->slug)->assertRedirect($article->url());
    }

    public function test_pinned_articles_come_first(): void
    {
        Article::factory()->create(['title' => 'Récent', 'published_at' => now()->subHour()]);
        Article::factory()->create(['title' => 'Ancien épinglé', 'published_at' => now()->subYear(), 'is_pinned' => true]);

        $this->get('/le-projet')->assertSeeInOrder(['Ancien épinglé', 'Récent']);
    }

    public function test_infinite_scroll_returns_json_pages(): void
    {
        Article::factory()->count(12)->create();

        $this->getJson('/le-projet?page=2', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()
            ->assertJsonStructure(['html', 'next'])
            ->assertJsonPath('next', null);
    }

    public function test_slugs_are_unique(): void
    {
        $a = Article::factory()->create(['title' => 'Même titre']);
        $b = Article::factory()->create(['title' => 'Même titre']);

        $this->assertSame('meme-titre', $a->slug);
        $this->assertSame('meme-titre-2', $b->slug);
    }

    public function test_markdown_youtube_links_become_embeds(): void
    {
        $article = Article::factory()->create(['body' => "Intro\n\nhttps://youtu.be/dQw4w9WgXcQ\n"]);

        $this->get($article->url())->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false);
    }

    public function test_cover_can_be_hidden_at_the_top_of_the_article(): void
    {
        $article = Article::factory()->create(['og_image' => 'articles/couverture.webp', 'og_image_alt' => 'Le parvis']);
        $this->get($article->url())->assertSee('article-cover', false);

        $article->update(['show_cover' => false]);
        $this->get($article->url())
            ->assertDontSee('article-cover', false)
            ->assertSee('<meta property="og:image" content="'.url('/storage/articles/couverture.webp').'">', false);
    }

    public function test_home_page_renders_without_settings(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_the_filter_only_shows_categories_with_published_articles(): void
    {
        Article::factory()->create(['category' => Category::Architecture]);
        Article::factory()->draft()->create(['category' => Category::Budget]);

        $this->get('/le-projet')->assertOk()
            ->assertSee('href="'.route('articles.category', Category::Architecture).'"', false)
            ->assertDontSee('href="'.route('articles.category', Category::Budget).'"', false) // seulement un brouillon
            ->assertDontSee('href="'.route('articles.category', Category::Presse).'"', false);

        // Catégorie vide affichée : son filtre reste visible (actif).
        $this->get('/le-projet/presse')->assertOk()
            ->assertSee('href="'.route('articles.category', Category::Presse).'"', false);
    }
}
