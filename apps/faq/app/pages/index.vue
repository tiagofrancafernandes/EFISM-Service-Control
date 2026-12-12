<script setup lang="ts">
import 'iconify-icon';

interface KbGroup {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    icon: string | null;
    articles_count?: number;
}

interface KbTag {
    name: Record<string, string> | string;
}

interface KbArticle {
    id: number;
    title: string;
    slug: string;
    summary: string | null;
    content: string;
    group?: KbGroup | null;
    tags?: KbTag[];
}

const config = useRuntimeConfig();
const searchQuery = ref('');
const selectedGroupId = ref<number | null>(null);
const selectedTag = ref('');
const tenantId = ref('');

const { data: groupsData } = await useFetch<{ data: KbGroup[] }>(
    () => `${config.public.apiBase}/knowledge-base/groups`,
    {
        headers: computed(() => (tenantId.value ? { 'X-Tenant-ID': tenantId.value } : {})),
        watch: [tenantId],
    }
);

const {
    data: articlesData,
    pending,
    refresh,
} = await useFetch<{ data: KbArticle[] }>(() => `${config.public.apiBase}/knowledge-base/articles`, {
    query: computed(() => ({
        q: searchQuery.value || undefined,
        group_id: selectedGroupId.value || undefined,
        tag: selectedTag.value || undefined,
        only_published: true,
    })),
    headers: computed(() => (tenantId.value ? { 'X-Tenant-ID': tenantId.value } : {})),
    watch: [searchQuery, selectedGroupId, selectedTag, tenantId],
});

const getTagLabel = (tag: KbTag): string => {
    if (typeof tag.name === 'string') {
        return tag.name;
    }
    return tag.name.pt || tag.name.en || Object.values(tag.name)[0] || '';
};
</script>

<template>
    <div class="min-h-screen bg-slate-50 text-slate-900">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex max-w-5xl items-center justify-between px-4 py-4">
                <div class="flex items-center gap-2.5">
                    <iconify-icon icon="tabler:book-2" class="h-7 w-7 text-indigo-600"></iconify-icon>
                    <div>
                        <h1 class="text-lg font-semibold tracking-tight">EFISM Base de Conhecimento</h1>
                        <p class="text-xs text-slate-500">Central de ajuda, tutoriais e documentação</p>
                    </div>
                </div>
                <input
                    v-model="tenantId"
                    type="text"
                    placeholder="Tenant ID (opcional)"
                    class="w-44 rounded-lg border border-slate-200 px-3 py-1.5 text-sm focus:border-indigo-500 focus:outline-none"
                />
            </div>
        </header>

        <main class="mx-auto max-w-5xl px-4 py-8">
            <div class="mb-8 rounded-2xl bg-indigo-600 p-6 text-white shadow-sm">
                <h2 class="mb-2 text-xl font-semibold">Como podemos ajudar?</h2>
                <div class="relative">
                    <iconify-icon
                        icon="tabler:search"
                        class="absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400"
                    ></iconify-icon>
                    <input
                        v-model="searchQuery"
                        type="search"
                        placeholder="Pesquise por título, conteúdo, grupo ou tag..."
                        class="w-full rounded-xl bg-white py-3 pl-11 pr-4 text-sm text-slate-900 placeholder-slate-400 focus:outline-none"
                    />
                </div>
            </div>

            <div v-if="groupsData?.data?.length" class="mb-8 flex flex-wrap gap-2">
                <button
                    type="button"
                    class="rounded-full px-3.5 py-1.5 text-sm font-medium transition"
                    :class="
                        selectedGroupId === null
                            ? 'bg-indigo-600 text-white'
                            : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100'
                    "
                    @click="selectedGroupId = null"
                >
                    Todos os grupos
                </button>
                <button
                    v-for="group in groupsData.data"
                    :key="group.id"
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-sm font-medium transition"
                    :class="
                        selectedGroupId === group.id
                            ? 'bg-indigo-600 text-white'
                            : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-slate-100'
                    "
                    @click="selectedGroupId = group.id"
                >
                    <iconify-icon :icon="group.icon || 'tabler:folder'" class="h-4 w-4"></iconify-icon>
                    {{ group.name }}
                </button>
            </div>

            <div v-if="pending" class="py-12 text-center text-sm text-slate-500">Carregando artigos...</div>

            <div
                v-else-if="!articlesData?.data?.length"
                class="rounded-xl border border-dashed border-slate-300 bg-white p-10 text-center"
            >
                <iconify-icon icon="tabler:file-search" class="mx-auto mb-2 h-10 w-10 text-slate-400"></iconify-icon>
                <p class="text-sm font-medium text-slate-700">Nenhum artigo encontrado</p>
                <p class="mt-1 text-xs text-slate-500">Tente buscar por outro termo ou limpar os filtros.</p>
            </div>

            <div v-else class="grid gap-4 md:grid-cols-2">
                <article
                    v-for="article in articlesData.data"
                    :key="article.id"
                    class="rounded-xl border border-slate-200 bg-white p-5 transition hover:border-indigo-300 hover:shadow-sm"
                >
                    <div class="mb-2 flex items-center justify-between gap-2">
                        <span
                            v-if="article.group"
                            class="inline-flex items-center gap-1 text-xs font-medium text-indigo-600"
                        >
                            <iconify-icon
                                :icon="article.group.icon || 'tabler:folder'"
                                class="h-3.5 w-3.5"
                            ></iconify-icon>
                            {{ article.group.name }}
                        </span>
                    </div>
                    <h3 class="text-base font-semibold text-slate-900">{{ article.title }}</h3>
                    <p v-if="article.summary" class="mt-1.5 line-clamp-2 text-sm text-slate-600">
                        {{ article.summary }}
                    </p>
                    <div v-if="article.tags?.length" class="mt-3 flex flex-wrap gap-1.5">
                        <button
                            v-for="(tag, idx) in article.tags"
                            :key="idx"
                            type="button"
                            class="rounded-md bg-slate-100 px-2 py-0.5 text-xs text-slate-600 hover:bg-indigo-50 hover:text-indigo-700"
                            @click="selectedTag = getTagLabel(tag)"
                        >
                            #{{ getTagLabel(tag) }}
                        </button>
                    </div>
                </article>
            </div>
        </main>
    </div>
</template>
