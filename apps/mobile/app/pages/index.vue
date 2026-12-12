<script setup lang="ts">
import 'iconify-icon';

const { isAuthenticated, user, tenant, permissions, hasPermission, login, logout } = useMobileAuth();

const tenantIdentifier = ref('');
const email = ref('');
const password = ref('');
const errorMessage = ref('');
const loading = ref(false);

const resourceModules = [
    {
        key: 'tickets',
        title: 'Chamados (Tickets)',
        description: 'Visualizar e responder chamados atribuídos',
        permission: 'tickets.view',
        icon: 'tabler:ticket',
    },
    {
        key: 'service_orders',
        title: 'Ordens de Serviço (OS)',
        description: 'Executar checklists, fotos e assinatura em campo',
        permission: 'service_orders.view',
        icon: 'tabler:clipboard-check',
    },
    {
        key: 'knowledge_base',
        title: 'Base de Conhecimento',
        description: 'Consultar tutoriais e procedimentos técnicos',
        permission: 'knowledge_base.view',
        icon: 'tabler:book-2',
    },
    {
        key: 'sla_manage',
        title: 'Gestão de SLA',
        description: 'Configurar regras de SLA do tenant',
        permission: 'sla.manage',
        icon: 'tabler:clock-exclamation',
    },
];

const visibleModules = computed(() => resourceModules.filter((mod) => hasPermission(mod.permission)));

const handleLogin = async () => {
    errorMessage.value = '';
    loading.value = true;
    try {
        await login(tenantIdentifier.value, email.value, password.value);
    } catch (err: unknown) {
        errorMessage.value =
            err instanceof Error ? err.message : 'Falha ao autenticar. Verifique tenant e credenciais.';
    } finally {
        loading.value = false;
    }
};
</script>

<template>
    <div class="min-h-screen bg-slate-950 text-slate-100">
        <div v-if="!isAuthenticated" class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-5 py-10">
            <div class="mb-6 text-center">
                <iconify-icon
                    icon="tabler:device-mobile-check"
                    class="mx-auto mb-2 h-12 w-12 text-indigo-400"
                ></iconify-icon>
                <h1 class="text-xl font-semibold">EFISM Mobile</h1>
                <p class="mt-1 text-sm text-slate-400">Informe o domínio ou ID do tenant e suas credenciais</p>
            </div>

            <form class="space-y-4 rounded-2xl border border-slate-800 bg-slate-900 p-6" @submit.prevent="handleLogin">
                <div>
                    <label class="mb-1.5 block text-xs font-medium text-slate-300">Domínio ou ID do Tenant</label>
                    <input
                        v-model="tenantIdentifier"
                        type="text"
                        required
                        placeholder="ex: acme ou acme.efism.app"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-medium text-slate-300">E-mail</label>
                    <input
                        v-model="email"
                        type="email"
                        required
                        placeholder="tecnico@empresa.com"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                    />
                </div>

                <div>
                    <label class="mb-1.5 block text-xs font-medium text-slate-300">Senha</label>
                    <input
                        v-model="password"
                        type="password"
                        required
                        placeholder="••••••••"
                        class="w-full rounded-xl border border-slate-700 bg-slate-950 px-3.5 py-2.5 text-sm text-white placeholder-slate-500 focus:border-indigo-500 focus:outline-none"
                    />
                </div>

                <p v-if="errorMessage" class="rounded-lg bg-rose-950/60 px-3 py-2 text-xs text-rose-300">
                    {{ errorMessage }}
                </p>

                <button
                    type="submit"
                    :disabled="loading"
                    class="flex w-full items-center justify-center gap-2 rounded-xl bg-indigo-600 py-2.5 text-sm font-medium text-white transition hover:bg-indigo-500 disabled:opacity-50"
                >
                    <iconify-icon icon="tabler:login" class="h-4 w-4"></iconify-icon>
                    {{ loading ? 'Entrando...' : 'Entrar' }}
                </button>
            </form>
        </div>

        <div v-else class="mx-auto max-w-md px-4 py-6">
            <header class="mb-6 flex items-center justify-between border-b border-slate-800 pb-4">
                <div>
                    <p class="text-xs text-indigo-400">{{ tenant?.name || tenant?.id }}</p>
                    <h2 class="text-base font-semibold">{{ user?.name }}</h2>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-700 px-3 py-1.5 text-xs text-slate-300 hover:bg-slate-800"
                    @click="logout"
                >
                    <iconify-icon icon="tabler:logout" class="h-4 w-4"></iconify-icon>
                    Sair
                </button>
            </header>

            <section class="space-y-3">
                <h3 class="text-xs font-semibold uppercase tracking-wider text-slate-400">Recursos Disponíveis</h3>

                <div
                    v-if="!visibleModules.length"
                    class="rounded-xl border border-dashed border-slate-800 p-6 text-center text-sm text-slate-400"
                >
                    Nenhum recurso habilitado para suas permissões atuais.
                </div>

                <div
                    v-for="mod in visibleModules"
                    :key="mod.key"
                    class="flex items-start gap-3.5 rounded-xl border border-slate-800 bg-slate-900 p-4"
                >
                    <iconify-icon :icon="mod.icon" class="mt-0.5 h-6 w-6 shrink-0 text-indigo-400"></iconify-icon>
                    <div>
                        <h4 class="text-sm font-medium text-white">{{ mod.title }}</h4>
                        <p class="mt-0.5 text-xs text-slate-400">{{ mod.description }}</p>
                    </div>
                </div>
            </section>

            <section class="mt-6 rounded-xl border border-slate-800 bg-slate-900/50 p-4">
                <p class="mb-2 text-xs font-medium text-slate-400">Permissões carregadas ({{ permissions.length }})</p>
                <div class="flex flex-wrap gap-1.5">
                    <span
                        v-for="perm in permissions"
                        :key="perm"
                        class="rounded-md bg-slate-800 px-2 py-0.5 text-[11px] text-slate-300"
                    >
                        {{ perm }}
                    </span>
                </div>
            </section>
        </div>
    </div>
</template>
