<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useAuthSession, useSubscription } from '@saas/ui';
import AdminPageShell from '../../../components/admin/AdminPageShell.vue';
import FormModalFooter from '../../../components/admin/FormModalFooter.vue';
import AppField from '../../../components/AppField.vue';
import AppModal from '../../../components/AppModal.vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import { useAdminApi } from '../../../composables/useAdminApi';
import { useDepartmentsAdmin } from '../../../composables/useAdminResources';
import type { Department } from '../../../types/api';
import { slugify } from '../../../utils/adminValidation';

definePageMeta({ layout: 'agent' });

const { hasPermission } = useAuthSession();
const subscription = useSubscription();
const crud = useDepartmentsAdmin(useAdminApi());
const { form, formErrors } = crud;

const canManage = computed(() => hasPermission('departments.manage') && !subscription.isReadOnly.value);
const toDelete = ref<Department | null>(null);
const isSlugTouched = ref(false);

// While creating, the slug follows the name until the user edits it by hand.
watch(
    () => form.value.name,
    (name) => {
        if (crud.editing.value === null && !isSlugTouched.value) {
            form.value.slug = slugify(name);
        }
    }
);

function openCreate(): void {
    isSlugTouched.value = false;
    crud.openCreate();
}

async function confirmDelete(): Promise<void> {
    if (toDelete.value !== null) {
        await crud.remove(toDelete.value);
    }

    toDelete.value = null;
}

onMounted(crud.load);
</script>

<template>
    <AdminPageShell
        :title="$t('departments.title')"
        :subtitle="$t('departments.subtitle')"
        :is-loading="crud.isLoading.value"
        :is-empty="crud.items.value.length === 0"
        :error="crud.error.value"
        :can-create="canManage"
        :create-label="$t('departments.new')"
        :meta="crud.meta.value"
        @create="openCreate"
        @search="crud.applySearch"
        @page="crud.goToPage"
    >
        <table class="w-full text-sm">
            <caption class="sr-only">
                {{ $t('departments.title') }}
            </caption>
            <thead class="app-table-head">
                <tr>
                    <th scope="col" class="px-4 py-3">{{ $t('departments.fields.name') }}</th>
                    <th scope="col" class="hidden px-4 py-3 sm:table-cell">{{ $t('departments.fields.email') }}</th>
                    <th scope="col" class="px-4 py-3">{{ $t('common.status') }}</th>
                    <th v-if="canManage" scope="col" class="px-4 py-3 text-right">{{ $t('common.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="department in crud.items.value" :key="department.id" data-test="row">
                    <td class="px-4 py-3">
                        <p class="font-medium">{{ department.name }}</p>
                        <p class="font-mono text-xs text-slate-500">{{ department.slug }}</p>
                    </td>
                    <td class="hidden px-4 py-3 sm:table-cell">{{ department.email }}</td>
                    <td class="space-x-1 px-4 py-3">
                        <span
                            v-if="department.is_default"
                            class="rounded-full bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-800"
                        >
                            {{ $t('common.default') }}
                        </span>
                        <span
                            :class="[
                                'rounded-full px-2 py-0.5 text-xs font-medium',
                                {
                                    'bg-emerald-100 text-emerald-800': department.is_active,
                                    'bg-slate-200 text-slate-700': !department.is_active,
                                },
                            ]"
                        >
                            {{ department.is_active ? $t('common.active') : $t('common.inactive') }}
                        </span>
                    </td>
                    <td v-if="canManage" class="px-4 py-3 text-right whitespace-nowrap">
                        <button
                            type="button"
                            data-test="edit"
                            class="rounded p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                            :aria-label="$t('common.editItem', { name: department.name })"
                            @click="crud.openEdit(department)"
                        >
                            <iconify-icon icon="tabler:pencil" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                        </button>
                        <button
                            type="button"
                            data-test="delete"
                            class="rounded p-1.5 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30"
                            :aria-label="$t('common.deleteItem', { name: department.name })"
                            @click="toDelete = department"
                        >
                            <iconify-icon icon="tabler:trash" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>

        <template #modals>
            <AppModal
                :open="crud.isFormOpen.value"
                :title="crud.editing.value ? $t('departments.edit') : $t('departments.new')"
                @close="crud.closeForm"
            >
                <form class="space-y-3" novalidate @submit.prevent="crud.save">
                    <AppField id="d-name" :label="$t('departments.fields.name')" :error="formErrors.name" required>
                        <template #default="{ invalid }">
                            <input
                                id="d-name"
                                v-model="form.name"
                                class="app-input"
                                :aria-invalid="invalid"
                                maxlength="255"
                            />
                        </template>
                    </AppField>
                    <AppField
                        id="d-slug"
                        :label="$t('departments.fields.slug')"
                        :error="formErrors.slug"
                        :hint="$t('departments.hints.slug')"
                        required
                    >
                        <template #default="{ invalid }">
                            <input
                                id="d-slug"
                                v-model="form.slug"
                                class="app-input font-mono"
                                :aria-invalid="invalid"
                                @input="isSlugTouched = true"
                            />
                        </template>
                    </AppField>
                    <AppField id="d-email" :label="$t('departments.fields.email')" :error="formErrors.email">
                        <template #default="{ invalid }">
                            <input
                                id="d-email"
                                v-model="form.email"
                                type="email"
                                class="app-input"
                                :aria-invalid="invalid"
                            />
                        </template>
                    </AppField>
                    <div class="flex flex-wrap gap-4 text-sm">
                        <label class="flex items-center gap-2">
                            <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-slate-300" />
                            {{ $t('common.active') }}
                        </label>
                        <label class="flex items-center gap-2">
                            <input v-model="form.is_default" type="checkbox" class="h-4 w-4 rounded border-slate-300" />
                            {{ $t('departments.fields.isDefault') }}
                        </label>
                    </div>
                    <FormModalFooter
                        :is-saving="crud.isSaving.value"
                        :error="crud.formError.value"
                        @cancel="crud.closeForm"
                    />
                </form>
            </AppModal>

            <ConfirmDialog
                :open="toDelete !== null"
                :title="$t('common.deleteTitle')"
                :message="$t('departments.deleteMessage', { name: toDelete?.name ?? '' })"
                :confirm-label="$t('common.delete')"
                @confirm="confirmDelete"
                @cancel="toDelete = null"
            />
        </template>
    </AdminPageShell>
</template>
