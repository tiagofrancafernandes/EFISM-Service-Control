<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\FaqArticle;
use App\Models\Tenant;
use App\Services\Domain\FaqArticleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithTenantSchemas;
use Tests\Concerns\MakesTenantApiRequests;
use Tests\TestCase;

class KnowledgeBaseTest extends TestCase
{
    use InteractsWithTenantSchemas;
    use MakesTenantApiRequests;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->createTenant();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function makeArticle(array $attributes = [], bool $published = true, ?Tenant $tenant = null): FaqArticle
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static function () use ($attributes, $published): FaqArticle {
            $factory = FaqArticle::factory();

            if ($published) {
                $factory = $factory->published();
            }

            return $factory->create($attributes);
        });
    }

    private function makeCategory(string $name, ?Tenant $tenant = null): Category
    {
        $tenant ??= $this->tenant;

        return $tenant->run(static fn (): Category => Category::factory()->create(['name' => $name]));
    }

    /**
     * @param array<string, string> $headers
     */
    private function publicGet(string $uri, ?Tenant $tenant = null, array $headers = []): TestResponse
    {
        $tenant ??= $this->tenant;
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(array_merge(['X-Tenant-ID' => (string) $tenant->getTenantKey()], $headers))
            ->getJson('/api/tenant/public/faq/' . $uri);
    }

    /**
     * @return array<string, array{UserRole}>
     */
    public static function readerRolesProvider(): array
    {
        return [
            'agent' => [UserRole::AGENT],
            'technician' => [UserRole::TECHNICIAN],
            'client' => [UserRole::CLIENT],
        ];
    }

    // ---------------------------------------------------------------- admin CRUD

    public function testAdminCreatesArticleWithCategoryAndTagsAndFindsItBroadlyHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $category = $this->makeCategory('Acesso e Segurança');

        $created = $this->api('POST', 'faq/articles', $token, [
            'title' => 'Como redefinir sua senha',
            'category_id' => $category->id,
            'summary' => 'Guia rápido de recuperação',
            'content' => 'Clique em esqueci minha senha na tela inicial.',
            'is_published' => true,
            'tags' => ['senha', 'acesso'],
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.title', 'Como redefinir sua senha')
            ->assertJsonPath('data.slug', 'como-redefinir-sua-senha')
            ->assertJsonPath('data.category.name', 'Acesso e Segurança')
            ->assertJsonPath('data.is_published', true)
            ->assertJsonPath('data.views_count', 0);

        $this->assertEqualsCanonicalizing(['senha', 'acesso'], $created->json('data.tags'));
        $this->assertNotNull($created->json('data.published_at'));
        $this->assertNotNull($created->json('data.author_id'));

        $this->api('GET', 'faq/articles?search=senha', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Como redefinir sua senha');

        $this->api('GET', 'faq/articles?search=Segurança', $token)->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', 'faq/articles?search=acesso', $token)->assertOk()->assertJsonCount(1, 'data');
    }

    public function testArticleDefaultsToDraftWithGeneratedSlugHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $first = $this->api('POST', 'faq/articles', $token, ['title' => 'Wi-Fi não conecta', 'content' => 'Reinicie o roteador.']);
        $second = $this->api('POST', 'faq/articles', $token, ['title' => 'Wi-Fi não conecta', 'content' => 'Outro texto.']);

        $first->assertCreated()->assertJsonPath('data.is_published', false)->assertJsonPath('data.published_at', null);
        $this->assertSame('wi-fi-nao-conecta', $first->json('data.slug'));
        $this->assertSame('wi-fi-nao-conecta-2', $second->json('data.slug'));
    }

    public function testAdminShowsUpdatesAndDeletesArticleHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $article = $this->makeArticle(['title' => 'Old', 'slug' => 'old-title']);
        $category = $this->makeCategory('Rede');

        $this->api('GET', 'faq/articles/old-title', $token)->assertOk()->assertJsonPath('data.title', 'Old');

        $this->api('PUT', 'faq/articles/' . $article->id, $token, [
            'title' => 'New title',
            'slug' => 'new-title',
            'category_id' => $category->id,
            'tags' => ['rede'],
        ])
            ->assertOk()
            ->assertJsonPath('data.title', 'New title')
            ->assertJsonPath('data.slug', 'new-title')
            ->assertJsonPath('data.category_id', $category->id)
            ->assertJsonPath('data.tags', ['rede']);

        $this->api('PUT', 'faq/articles/' . $article->id, $token, ['tags' => []])
            ->assertOk()
            ->assertJsonPath('data.tags', [])
            ->assertJsonPath('data.title', 'New title');

        $this->api('DELETE', 'faq/articles/' . $article->id, $token)->assertOk();
        $this->api('GET', 'faq/articles/new-title', $token)->assertNotFound();
        $this->assertSame(0, $this->tenant->run(static fn (): int => DB::table('taggables')->count()));
    }

    public function testUpdateKeepsOtherFieldsWhenPartialHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $article = $this->makeArticle(['summary' => 'Keep me', 'content' => 'Body']);

        $this->api('PUT', 'faq/articles/' . $article->id, $token, ['title' => 'Only title'])
            ->assertOk()
            ->assertJsonPath('data.summary', 'Keep me')
            ->assertJsonPath('data.content', 'Body')
            ->assertJsonPath('data.is_published', true);
    }

    public function testPublishAndUnpublishHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $article = $this->makeArticle(['slug' => 'toggle'], false);

        $this->publicGet('articles/toggle')->assertNotFound();

        $published = $this->api('POST', 'faq/articles/' . $article->id . '/publish', $token);
        $published->assertOk()->assertJsonPath('data.is_published', true);
        $this->assertNotNull($published->json('data.published_at'));
        $this->publicGet('articles/toggle')->assertOk();

        $this->api('POST', 'faq/articles/' . $article->id . '/unpublish', $token)
            ->assertOk()
            ->assertJsonPath('data.is_published', false)
            ->assertJsonPath('data.published_at', null);
        $this->publicGet('articles/toggle')->assertNotFound();
    }

    public function testUpdateCanTogglePublicationHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $article = $this->makeArticle([], false);

        $this->api('PUT', 'faq/articles/' . $article->id, $token, ['is_published' => true])
            ->assertOk()
            ->assertJsonPath('data.is_published', true);

        $this->api('PUT', 'faq/articles/' . $article->id, $token, ['is_published' => false])
            ->assertOk()
            ->assertJsonPath('data.is_published', false)
            ->assertJsonPath('data.published_at', null);
    }

    public function testRepublishingKeepsOriginalPublishedAtHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $article = $this->makeArticle(['published_at' => now()->subDays(5)]);

        $this->api('PUT', 'faq/articles/' . $article->id, $token, ['is_published' => true])->assertOk();

        $publishedAt = $this->tenant->run(static fn () => FaqArticle::query()->find($article->id)?->published_at);

        $this->assertTrue($publishedAt->lessThan(now()->subDays(4)));
    }

    public function testDeletingCategoryKeepsArticleUncategorizedHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $category = $this->makeCategory('Temporary');
        $article = $this->makeArticle(['category_id' => $category->id]);

        $this->api('DELETE', 'categories/' . $category->id, $token)->assertOk();

        $this->api('GET', 'faq/articles/' . $article->slug, $token)
            ->assertOk()
            ->assertJsonPath('data.category_id', null);
    }

    // ---------------------------------------------------------------- admin sad paths

    public function testCreatingArticleRequiresTitleAndContentSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'faq/articles', $token, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'content']);
    }

    public function testInvalidPayloadIsRejectedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'faq/articles', $token, [
            'title' => 'Ok',
            'content' => 'Ok',
            'slug' => 'Not A Slug!',
            'category_id' => 9999,
            'is_published' => 'maybe',
            'tags' => 'single',
        ])->assertUnprocessable()->assertJsonValidationErrors(['slug', 'category_id', 'is_published', 'tags']);

        $this->api('POST', 'faq/articles', $token, [
            'title' => str_repeat('a', 256),
            'content' => 'Ok',
            'tags' => [str_repeat('t', 101)],
        ])->assertUnprocessable()->assertJsonValidationErrors(['title', 'tags.0']);
    }

    public function testSlugMustBeUniqueWithinTenantSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->makeArticle(['slug' => 'taken']);
        $other = $this->makeArticle(['slug' => 'other']);

        $this->api('POST', 'faq/articles', $token, ['title' => 'Dup', 'content' => 'x', 'slug' => 'taken'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);

        $this->api('PUT', 'faq/articles/' . $other->id, $token, ['slug' => 'taken'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug']);

        $this->api('PUT', 'faq/articles/' . $other->id, $token, ['slug' => 'other', 'title' => 'Same slug is fine'])
            ->assertOk();
    }

    public function testSameSlugIsAllowedInAnotherTenantHappyPath(): void
    {
        $tenantB = $this->createTenant();
        $this->makeArticle(['slug' => 'shared-slug']);
        $tokenB = $this->tokenFor(UserRole::ADMIN, $tenantB);

        $this->api('POST', 'faq/articles', $tokenB, ['title' => 'Shared', 'content' => 'x', 'slug' => 'shared-slug'], $tenantB)
            ->assertCreated()
            ->assertJsonPath('data.slug', 'shared-slug');
    }

    public function testMissingArticleReturnsNotFoundSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('PUT', 'faq/articles/9999', $token, ['title' => 'x'])->assertNotFound();
        $this->api('DELETE', 'faq/articles/9999', $token)->assertNotFound();
        $this->api('POST', 'faq/articles/9999/publish', $token)->assertNotFound();
        $this->api('POST', 'faq/articles/9999/unpublish', $token)->assertNotFound();
        $this->api('GET', 'faq/articles/missing-slug', $token)->assertNotFound();
    }

    // ---------------------------------------------------------------- roles

    #[DataProvider('readerRolesProvider')]
    public function testReadersOnlySeePublishedArticlesHappyPath(UserRole $role): void
    {
        $token = $this->tokenFor($role);
        $this->makeArticle(['title' => 'Published one', 'slug' => 'published-one']);
        $this->makeArticle(['title' => 'Draft one', 'slug' => 'draft-one'], false);

        $this->api('GET', 'faq/articles', $token)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'published-one');

        // The draft filter is ignored for readers: they can never reach drafts.
        $this->api('GET', 'faq/articles?is_published=0', $token)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'published-one');
        $this->api('GET', 'faq/articles/published-one', $token)->assertOk()->assertJsonPath('data.title', 'Published one');
        $this->api('GET', 'faq/articles/draft-one', $token)->assertNotFound();
    }

    #[DataProvider('readerRolesProvider')]
    public function testReadersCannotWriteSadPath(UserRole $role): void
    {
        $token = $this->tokenFor($role);
        $article = $this->makeArticle();

        $this->api('POST', 'faq/articles', $token, ['title' => 'x', 'content' => 'y'])->assertForbidden();
        $this->api('PUT', 'faq/articles/' . $article->id, $token, ['title' => 'x'])->assertForbidden();
        $this->api('DELETE', 'faq/articles/' . $article->id, $token)->assertForbidden();
        $this->api('POST', 'faq/articles/' . $article->id . '/publish', $token)->assertForbidden();
        $this->api('POST', 'faq/articles/' . $article->id . '/unpublish', $token)->assertForbidden();

        $this->assertSame(1, $this->tenant->run(static fn (): int => FaqArticle::query()->count()));
    }

    public function testAdminSeesDraftsAndCanFilterByPublicationHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $this->makeArticle(['slug' => 'live']);
        $this->makeArticle(['slug' => 'wip'], false);

        $this->api('GET', 'faq/articles', $token)->assertOk()->assertJsonCount(2, 'data');
        $this->api('GET', 'faq/articles?is_published=0', $token)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'wip');
        $this->api('GET', 'faq/articles?is_published=1', $token)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'live');
        $this->api('GET', 'faq/articles/wip', $token)->assertOk();
    }

    public function testAdminPreviewOfDraftDoesNotCountViewSadPath(): void
    {
        $token = $this->tokenFor(UserRole::ADMIN);
        $article = $this->makeArticle(['slug' => 'wip'], false);

        $this->api('GET', 'faq/articles/wip', $token)->assertOk()->assertJsonPath('data.views_count', 0);
        $this->assertSame(0, $this->tenant->run(static fn (): int => (int) FaqArticle::query()->find($article->id)?->views_count));
    }

    // ---------------------------------------------------------------- search / filters

    public function testSearchFindsByTitleSummaryContentCategoryAndTagHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::CLIENT);
        $category = $this->makeCategory('Impressoras');
        $this->makeArticle(['title' => 'Troca de toner', 'summary' => 'resumo-alfa', 'content' => 'texto-beta', 'category_id' => $category->id]);
        $this->tenant->run(static fn () => FaqArticle::query()->first()?->attachTag('suprimentos'));
        $this->makeArticle(['title' => 'Outro assunto', 'summary' => 'x', 'content' => 'y']);

        foreach (['toner', 'ALFA', 'beta', 'impressoras', 'suprimentos'] as $term) {
            $this->api('GET', 'faq/articles?search=' . $term, $token)
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.title', 'Troca de toner');
        }
    }

    public function testSearchWithNoResultsReturnsEmptyListHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::CLIENT);
        $this->makeArticle();

        $this->api('GET', 'faq/articles?search=zzzz-nothing', $token)
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.total', 0);
    }

    public function testEmptySearchReturnsEverythingPublishedHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::CLIENT);
        $this->makeArticle();
        $this->makeArticle();

        $this->api('GET', 'faq/articles?search=', $token)->assertOk()->assertJsonCount(2, 'data');
        $this->api('GET', 'faq/articles?search=%20%20', $token)->assertOk()->assertJsonCount(2, 'data');
    }

    public function testSearchTreatsWildcardsLiterallySadPath(): void
    {
        $token = $this->tokenFor(UserRole::CLIENT);
        $this->makeArticle(['title' => 'Discount 100% off', 'content' => 'x']);
        $this->makeArticle(['title' => 'Plain', 'content' => 'x']);

        $this->api('GET', 'faq/articles?search=%25', $token)->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', 'faq/articles?search=_', $token)->assertOk()->assertJsonCount(0, 'data');
    }

    public function testCategoryAndTagFiltersHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::AGENT);
        $categoryA = $this->makeCategory('A');
        $categoryB = $this->makeCategory('B');
        $a = $this->makeArticle(['category_id' => $categoryA->id]);
        $this->makeArticle(['category_id' => $categoryB->id]);
        $this->tenant->run(static fn () => FaqArticle::query()->find($a->id)?->attachTag('vpn'));

        $this->api('GET', 'faq/articles?category_id=' . $categoryA->id, $token)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a->id);
        $this->api('GET', 'faq/articles?tag=vpn', $token)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a->id);
        $this->api('GET', 'faq/articles?tag=unknown', $token)->assertOk()->assertJsonCount(0, 'data');
        $this->api('GET', 'faq/articles?category_id=' . $categoryA->id . '&tag=unknown', $token)->assertOk()->assertJsonCount(0, 'data');
    }

    public function testPaginationHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::CLIENT);

        for ($index = 0; $index < 3; $index++) {
            $this->makeArticle();
        }

        $this->api('GET', 'faq/articles?per_page=2', $token)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function testInvalidQueryParametersAreRejectedSadPath(): void
    {
        $token = $this->tokenFor(UserRole::CLIENT);

        $this->api('GET', 'faq/articles?per_page=0', $token)->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
        $this->api('GET', 'faq/articles?per_page=101', $token)->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
        $this->api('GET', 'faq/articles?category_id=abc', $token)->assertUnprocessable()->assertJsonValidationErrors(['category_id']);
        $this->api('GET', 'faq/articles?search=' . str_repeat('a', 256), $token)->assertUnprocessable()->assertJsonValidationErrors(['search']);
    }

    // ---------------------------------------------------------------- authentication

    public function testAuthenticatedEndpointsRequireAuthenticationSadPath(): void
    {
        $article = $this->makeArticle();

        $this->api('GET', 'faq/articles', null)->assertUnauthorized();
        $this->api('GET', 'faq/articles/' . $article->slug, null)->assertUnauthorized();
        $this->api('POST', 'faq/articles', null, ['title' => 'x', 'content' => 'y'])->assertUnauthorized();
        $this->api('PUT', 'faq/articles/' . $article->id, null, ['title' => 'x'])->assertUnauthorized();
        $this->api('DELETE', 'faq/articles/' . $article->id, null)->assertUnauthorized();
        $this->api('POST', 'faq/articles/' . $article->id . '/publish', null)->assertUnauthorized();
        $this->api('POST', 'faq/articles/' . $article->id . '/unpublish', null)->assertUnauthorized();
    }

    public function testRequestWithoutTenantIsRejectedSadPath(): void
    {
        $this->getJson('/api/tenant/public/faq/articles')->assertNotFound()->assertJsonPath('error', 'TENANT_NOT_FOUND');
    }

    // ---------------------------------------------------------------- public routes

    public function testPublicListShowsOnlyPublishedArticlesHappyPath(): void
    {
        $category = $this->makeCategory('Rede');
        $this->makeArticle(['title' => 'Visible', 'slug' => 'visible', 'category_id' => $category->id]);
        $this->makeArticle(['title' => 'Secret draft', 'slug' => 'secret-draft'], false);

        $response = $this->publicGet('articles');

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'visible');
        $this->assertStringNotContainsString('Secret draft', (string) $response->getContent());

        $this->publicGet('articles?search=secret')->assertOk()->assertJsonCount(0, 'data');
        $this->publicGet('articles?is_published=0')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'visible');
        $this->publicGet('articles?category_id=' . $category->id)->assertOk()->assertJsonCount(1, 'data');
        $this->publicGet('articles?category_id=9999')->assertOk()->assertJsonCount(0, 'data');
    }

    public function testPublicShowReturnsArticleAndHidesDraftsHappyPath(): void
    {
        $this->makeArticle(['title' => 'Visible', 'slug' => 'visible', 'content' => 'Body text']);
        $this->makeArticle(['slug' => 'secret-draft'], false);

        $this->publicGet('articles/visible')
            ->assertOk()
            ->assertJsonPath('data.title', 'Visible')
            ->assertJsonPath('data.content', 'Body text');

        $this->publicGet('articles/secret-draft')->assertNotFound();
        $this->publicGet('articles/does-not-exist')->assertNotFound();
    }

    public function testPublicSearchAndTagFilterHappyPath(): void
    {
        $this->makeArticle(['title' => 'Reset password', 'slug' => 'reset']);
        $this->makeArticle(['title' => 'Other', 'slug' => 'other']);
        $this->tenant->run(static fn () => FaqArticle::query()->where('slug', 'reset')->first()?->attachTag('login'));

        $this->publicGet('articles?search=password')->assertOk()->assertJsonCount(1, 'data');
        $this->publicGet('articles?search=nothing-here')->assertOk()->assertJsonCount(0, 'data');
        $this->publicGet('articles?tag=login')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'reset');
        $this->publicGet('articles?per_page=500')->assertUnprocessable()->assertJsonValidationErrors(['per_page']);
    }

    public function testPublicCategoriesListsOnlyCategoriesWithPublishedArticlesHappyPath(): void
    {
        $withPublished = $this->makeCategory('With published');
        $onlyDraft = $this->makeCategory('Only draft');
        $this->makeCategory('Empty');
        $this->makeArticle(['category_id' => $withPublished->id]);
        $this->makeArticle(['category_id' => $withPublished->id]);
        $this->makeArticle(['category_id' => $onlyDraft->id], false);

        $response = $this->publicGet('categories');

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'With published');
        $this->assertSame(2, $response->json('data.0.articles_count'));
    }

    public function testPublicRoutesStayReachableWhenSubscriptionExpiredHappyPath(): void
    {
        $expired = $this->createTenant([
            'status' => TenantStatus::ACTIVE,
            'paid_until' => now()->utc()->subDays(60),
        ]);
        $this->makeArticle(['slug' => 'still-readable'], true, $expired);

        $this->publicGet('articles', $expired)->assertOk()->assertJsonCount(1, 'data');
        $this->publicGet('articles/still-readable', $expired)->assertOk();
    }

    // ---------------------------------------------------------------- subscription

    public function testExpiredSubscriptionBlocksWritesButAllowsReadsSadPath(): void
    {
        $expired = $this->createTenant([
            'status' => TenantStatus::ACTIVE,
            'paid_until' => now()->utc()->subDays(60),
        ]);
        $admin = $this->tokenFor(UserRole::ADMIN, $expired);
        $article = $this->makeArticle([], true, $expired);

        $this->api('POST', 'faq/articles', $admin, ['title' => 'x', 'content' => 'y'], $expired)->assertForbidden();
        $this->api('PUT', 'faq/articles/' . $article->id, $admin, ['title' => 'x'], $expired)->assertForbidden();
        $this->api('DELETE', 'faq/articles/' . $article->id, $admin, [], $expired)->assertForbidden();
        $this->api('POST', 'faq/articles/' . $article->id . '/unpublish', $admin, [], $expired)->assertForbidden();
        $this->api('POST', 'faq/articles/' . $article->id . '/publish', $admin, [], $expired)->assertForbidden();

        $this->api('GET', 'faq/articles', $admin, [], $expired)->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', 'faq/articles/' . $article->slug, $admin, [], $expired)->assertOk();
    }

    // ---------------------------------------------------------------- isolation

    public function testTenantNeverSeesArticlesOfAnotherTenantSadPath(): void
    {
        $tenantB = $this->createTenant();
        $this->makeArticle(['title' => 'Only in A', 'slug' => 'only-in-a']);
        $this->makeArticle(['title' => 'Only in B', 'slug' => 'only-in-b'], true, $tenantB);
        $articleB = $this->makeArticle(['slug' => 'b-second'], true, $tenantB);

        $tokenA = $this->tokenFor(UserRole::ADMIN);
        $clientA = $this->tokenFor(UserRole::CLIENT);

        $this->api('GET', 'faq/articles', $tokenA)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'only-in-a');
        $this->api('GET', 'faq/articles/only-in-b', $tokenA)->assertNotFound();
        $this->api('GET', 'faq/articles/only-in-b', $clientA)->assertNotFound();
        $this->api('GET', 'faq/articles?search=Only in B', $tokenA)->assertOk()->assertJsonCount(0, 'data');
        $this->publicGet('articles/only-in-b')->assertNotFound();
        $this->publicGet('articles?search=B')->assertOk()->assertJsonMissing(['slug' => 'only-in-b']);

        $this->api('PUT', 'faq/articles/' . $articleB->id, $tokenA, ['title' => 'Hacked'])->assertNotFound();
        $this->api('DELETE', 'faq/articles/' . $articleB->id, $tokenA)->assertNotFound();
        $this->assertSame(2, $tenantB->run(static fn (): int => FaqArticle::query()->count()));
    }

    public function testTokenOfOneTenantIsRejectedInAnotherTenantSadPath(): void
    {
        $tenantB = $this->createTenant();
        $tokenA = $this->tokenFor(UserRole::ADMIN);

        $this->api('GET', 'faq/articles', $tokenA, [], $tenantB)->assertUnauthorized();
    }

    public function testCategoryOfAnotherTenantCannotBeLinkedSadPath(): void
    {
        $tenantB = $this->createTenant();
        $foreign = $this->makeCategory('Foreign', $tenantB);
        $token = $this->tokenFor(UserRole::ADMIN);

        $this->api('POST', 'faq/articles', $token, ['title' => 'x', 'content' => 'y', 'category_id' => $foreign->id + 500])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['category_id']);
    }

    // ---------------------------------------------------------------- views counter

    public function testViewIsCountedOncePerVisitorWithinWindowHappyPath(): void
    {
        $article = $this->makeArticle(['slug' => 'counted']);

        $this->publicGet('articles/counted')->assertOk()->assertJsonPath('data.views_count', 1);
        $this->publicGet('articles/counted')->assertOk()->assertJsonPath('data.views_count', 1);
        $this->publicGet('articles/counted')->assertOk()->assertJsonPath('data.views_count', 1);

        $this->assertSame(1, $this->tenant->run(static fn (): int => (int) FaqArticle::query()->find($article->id)?->views_count));
    }

    public function testDifferentVisitorsAreCountedSeparatelyHappyPath(): void
    {
        $article = $this->makeArticle(['slug' => 'counted']);

        $this->publicGet('articles/counted', null, ['User-Agent' => 'Mozilla/5.0 Firefox'])->assertJsonPath('data.views_count', 1);
        $this->publicGet('articles/counted', null, ['User-Agent' => 'Mozilla/5.0 Chrome'])->assertJsonPath('data.views_count', 2);

        $this->app['auth']->forgetGuards();
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.8.7'])
            ->withHeaders(['X-Tenant-ID' => (string) $this->tenant->getTenantKey(), 'User-Agent' => 'Mozilla/5.0 Chrome'])
            ->getJson('/api/tenant/public/faq/articles/counted')
            ->assertJsonPath('data.views_count', 3);

        $this->assertSame(3, $this->tenant->run(static fn (): int => (int) FaqArticle::query()->find($article->id)?->views_count));
    }

    public function testBotsDoNotInflateViewsSadPath(): void
    {
        $article = $this->makeArticle(['slug' => 'counted']);

        foreach (['Googlebot/2.1', 'curl/8.0', 'Mozilla/5.0 (compatible; bingbot/2.0)', 'python-requests/2.31', 'HeadlessChrome/120'] as $agent) {
            $this->publicGet('articles/counted', null, ['User-Agent' => $agent])->assertOk()->assertJsonPath('data.views_count', 0);
        }

        $this->assertSame(0, $this->tenant->run(static fn (): int => (int) FaqArticle::query()->find($article->id)?->views_count));
    }

    public function testSameVisitorIsCountedAgainAfterWindowHappyPath(): void
    {
        $this->makeArticle(['slug' => 'counted']);

        $this->publicGet('articles/counted')->assertJsonPath('data.views_count', 1);
        $this->publicGet('articles/counted')->assertJsonPath('data.views_count', 1);

        $this->travel(FaqArticleService::VIEW_WINDOW_MINUTES + 1)->minutes();

        $this->publicGet('articles/counted')->assertJsonPath('data.views_count', 2);
        $this->publicGet('articles/counted')->assertJsonPath('data.views_count', 2);
    }

    public function testBotDetectionRule(): void
    {
        $this->assertTrue(FaqArticleService::isBot(null));
        $this->assertTrue(FaqArticleService::isBot('   '));
        $this->assertTrue(FaqArticleService::isBot('Slackbot-LinkExpanding 1.0'));
        $this->assertFalse(FaqArticleService::isBot('Mozilla/5.0 (X11; Linux x86_64) Firefox/120.0'));
    }

    public function testViewsOfSameVisitorAreCountedPerArticleAndTenantHappyPath(): void
    {
        $tenantB = $this->createTenant();
        $this->makeArticle(['slug' => 'one']);
        $this->makeArticle(['slug' => 'two']);
        $this->makeArticle(['slug' => 'one'], true, $tenantB);

        $this->publicGet('articles/one')->assertJsonPath('data.views_count', 1);
        $this->publicGet('articles/two')->assertJsonPath('data.views_count', 1);
        $this->publicGet('articles/one', $tenantB)->assertJsonPath('data.views_count', 1);
    }

    public function testAuthenticatedReaderViewsAreDeduplicatedHappyPath(): void
    {
        $token = $this->tokenFor(UserRole::CLIENT);
        $this->makeArticle(['slug' => 'portal']);

        $this->api('GET', 'faq/articles/portal', $token)->assertJsonPath('data.views_count', 1);
        $this->api('GET', 'faq/articles/portal', $token)->assertJsonPath('data.views_count', 1);
    }

    // ---------------------------------------------------------------- legacy central data

    public function testSchemaOfArticlesLivesInTenantSchemaOnlyHappyPath(): void
    {
        $this->assertTrue($this->tenant->run(static fn (): bool => Schema::hasTable('faq_articles')));
        $this->assertFalse(Schema::hasTable('knowledge_base_articles'));
        $this->assertFalse(Schema::hasTable('knowledge_base_groups'));
    }

    public function testLegacyCentralRowsAreCopiedIntoTenantSchemaHappyPath(): void
    {
        $this->createLegacyTables();
        $this->seedLegacyRows($this->tenant);

        (require database_path('migrations/2026_12_13_000100_move_knowledge_base_to_tenant_schemas.php'))->up();

        $this->assertFalse(Schema::hasTable('knowledge_base_articles'));
        $this->assertFalse(Schema::hasTable('legacy_knowledge_base_articles'));

        $article = $this->tenant->run(static fn (): ?FaqArticle => FaqArticle::query()->with(['category', 'tags'])->where('slug', 'como-redefinir')->first());

        $this->assertNotNull($article);
        $this->assertSame('Como redefinir', $article->title);
        $this->assertTrue($article->is_published);
        $this->assertSame(7, $article->views_count);
        $this->assertSame('Acesso', $article->category?->name);
        $this->assertSame(['senha'], $article->tags->pluck('name')->all());
        $this->assertNull($article->author_id);
    }

    public function testLegacyRowsWithoutTenantAreKeptAsLegacyTablesSadPath(): void
    {
        $this->createLegacyTables();
        $this->seedLegacyRows(null);

        (require database_path('migrations/2026_12_13_000100_move_knowledge_base_to_tenant_schemas.php'))->up();

        $this->assertFalse(Schema::hasTable('knowledge_base_articles'));
        $this->assertTrue(Schema::hasTable('legacy_knowledge_base_articles'));
        $this->assertSame(1, DB::table('legacy_knowledge_base_articles')->count());
        $this->assertSame(0, $this->tenant->run(static fn (): int => FaqArticle::query()->count()));
    }

    private function createLegacyTables(): void
    {
        (require database_path('migrations/2026_12_12_172500_create_knowledge_base_tables.php'))->up();
    }

    private function seedLegacyRows(?Tenant $tenant): void
    {
        $tenantId = $tenant?->getTenantKey();
        $now = now();

        $groupId = DB::table('knowledge_base_groups')->insertGetId([
            'tenant_id' => $tenantId,
            'name' => 'Acesso',
            'slug' => 'acesso',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $articleId = DB::table('knowledge_base_articles')->insertGetId([
            'tenant_id' => $tenantId,
            'group_id' => $groupId,
            'title' => 'Como redefinir',
            'slug' => 'como-redefinir',
            'content' => 'Conteúdo',
            'is_published' => true,
            'views_count' => 7,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $tagId = DB::table('tags')->insertGetId([
            'name' => json_encode(['en' => 'senha']),
            'slug' => json_encode(['en' => 'senha']),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('taggables')->insert([
            'tag_id' => $tagId,
            'taggable_type' => 'App\\Models\\KnowledgeBaseArticle',
            'taggable_id' => $articleId,
        ]);
    }
}
