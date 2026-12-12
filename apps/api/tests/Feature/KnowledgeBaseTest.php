<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class KnowledgeBaseTest extends TestCase
{
    use RefreshDatabase;

    public function testAuthenticatedUserCanCreateGroupAndArticleWithTagsAndSearchBroadly(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $groupResponse = $this->withHeaders(['X-Tenant-ID' => 'acme'])
            ->postJson('/api/knowledge-base/groups', [
                'name' => 'Acesso e Segurança',
                'description' => 'Tutoriais de login',
                'icon' => 'tabler:shield-lock',
            ]);

        $groupResponse->assertCreated();
        $groupId = $groupResponse->json('data.id');

        $articleResponse = $this->withHeaders(['X-Tenant-ID' => 'acme'])
            ->postJson('/api/knowledge-base/articles', [
                'title' => 'Como redefinir sua senha',
                'group_id' => $groupId,
                'summary' => 'Guia rápido de recuperação',
                'content' => 'Clique em esqueci minha senha na tela inicial.',
                'is_published' => true,
                'tags' => ['senha', 'acesso'],
            ]);

        $articleResponse->assertCreated();

        // Broad search by tag
        $searchByTag = $this->withHeaders(['X-Tenant-ID' => 'acme'])
            ->getJson('/api/knowledge-base/articles?q=senha');

        $searchByTag->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Como redefinir sua senha');

        // Broad search by group name
        $searchByGroup = $this->withHeaders(['X-Tenant-ID' => 'acme'])
            ->getJson('/api/knowledge-base/articles?q=Segurança');

        $searchByGroup->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function testUnauthenticatedUserCannotCreateArticle(): void
    {
        $response = $this->postJson('/api/knowledge-base/articles', [
            'title' => 'Artigo não autorizado',
            'content' => 'Conteúdo',
        ]);

        $response->assertUnauthorized();
    }

    public function testCreatingArticleRequiresTitleAndContent(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/knowledge-base/articles', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'content']);
    }
}
