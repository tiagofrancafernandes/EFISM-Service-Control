<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\FaqArticle;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The knowledge base moved from central tables (with a tenant_id column) to the `faq_articles` table of each
 * tenant schema. Existing central rows are copied into the schema of their tenant (groups become categories,
 * authors are matched by e-mail). Central tables are dropped only when every row was migrated; otherwise
 * (rows without a known tenant) they are kept renamed as legacy_* so no data is lost.
 */
return new class() extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('knowledge_base_articles')) {
            return;
        }

        $orphans = $this->migrateRows();

        if ($orphans > 0) {
            Schema::rename('knowledge_base_articles', 'legacy_knowledge_base_articles');
            Schema::rename('knowledge_base_groups', 'legacy_knowledge_base_groups');

            return;
        }

        Schema::dropIfExists('knowledge_base_articles');
        Schema::dropIfExists('knowledge_base_groups');
    }

    public function down(): void
    {
        // Irreversible data move: the central tables are intentionally not recreated.
    }

    /**
     * @return int Number of central articles that could not be copied into a tenant schema.
     */
    private function migrateRows(): int
    {
        $orphans = 0;
        $articles = DB::table('knowledge_base_articles')->orderBy('id')->get();

        foreach ($articles as $row) {
            $tenant = $row->tenant_id === null ? null : Tenant::query()->find($row->tenant_id);

            if ($tenant === null || !$this->schemaExists($tenant)) {
                $orphans++;

                continue;
            }

            $this->copyArticle($tenant, $row);
        }

        return $orphans;
    }

    private function schemaExists(Tenant $tenant): bool
    {
        $schema = (string) config('tenancy.database.prefix', 'tenant') . $tenant->getTenantKey() . (string) config('tenancy.database.suffix', '');

        return DB::table('information_schema.schemata')->where('schema_name', $schema)->exists();
    }

    private function copyArticle(Tenant $tenant, object $row): void
    {
        $group = $row->group_id === null ? null : DB::table('knowledge_base_groups')->find($row->group_id);
        $authorEmail = $row->author_id === null ? null : DB::table('users')->where('id', $row->author_id)->value('email');
        $tags = $this->tagNames((int) $row->id);

        $tenant->run(static function () use ($row, $group, $authorEmail, $tags): void {
            if (FaqArticle::query()->where('slug', $row->slug)->exists()) {
                return;
            }

            $categoryId = null;

            if ($group !== null) {
                $categoryId = Category::query()->firstOrCreate(
                    ['parent_id' => null, 'name' => $group->name],
                    ['description' => $group->description, 'level' => 1, 'is_active' => (bool) $group->is_active],
                )->getKey();
            }

            $authorId = null;

            if ($authorEmail !== null) {
                $authorId = User::query()->where('email', $authorEmail)->value('id');
            }

            $article = FaqArticle::query()->create([
                'title' => $row->title,
                'slug' => $row->slug,
                'summary' => $row->summary,
                'content' => $row->content,
                'category_id' => $categoryId,
                'author_id' => $authorId,
                'is_published' => (bool) $row->is_published,
                'published_at' => $row->is_published ? $row->updated_at : null,
                'views_count' => (int) $row->views_count,
            ]);

            if ($tags !== []) {
                $article->syncTags($tags);
            }
        });
    }

    /**
     * @return list<string>
     */
    private function tagNames(int $articleId): array
    {
        if (!Schema::hasTable('taggables')) {
            return [];
        }

        $rawNames = DB::table('taggables')
            ->join('tags', 'tags.id', '=', 'taggables.tag_id')
            ->where('taggables.taggable_type', 'App\\Models\\KnowledgeBaseArticle')
            ->where('taggables.taggable_id', $articleId)
            ->pluck('tags.name');

        $names = [];

        foreach ($rawNames as $rawName) {
            $decoded = json_decode((string) $rawName, true);
            $name = is_array($decoded) ? (string) reset($decoded) : (string) $rawName;

            if ($name !== '') {
                $names[] = $name;
            }
        }

        return $names;
    }
};
