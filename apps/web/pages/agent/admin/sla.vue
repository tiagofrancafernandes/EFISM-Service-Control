<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { BaseButton, useAuthSession, useSubscription } from '@saas/ui';
import AdminPageShell from '../../../components/admin/AdminPageShell.vue';
import FormModalFooter from '../../../components/admin/FormModalFooter.vue';
import AppField from '../../../components/AppField.vue';
import AppModal from '../../../components/AppModal.vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import ErrorNotice from '../../../components/ErrorNotice.vue';
import { useAdminApi } from '../../../composables/useAdminApi';
import { useSlaPoliciesAdmin } from '../../../composables/useAdminResources';
import { useSlaTemplates } from '../../../composables/useSlaTemplates';
import { TICKET_PRIORITIES, type SlaPolicy } from '../../../types/api';
import { mapApiError, type MappedApiError } from '../../../utils/apiError';
import { formatMinutes } from '../../../utils/format';

definePageMeta({ layout: 'agent' });

const api = useAdminApi();
const { hasPermission } = useAuthSession();
const subscription = useSubscription();
const crud = useSlaPoliciesAdmin(api);
const templates = useSlaTemplates(api, () => crud.load());
const { form, formErrors } = crud;

const canManage = computed(() => hasPermission('sla.manage') && !subscription.isReadOnly.value);
const toDelete = ref<SlaPolicy | null>(null);
const isImportOpen = ref(false);
const defaultError = ref<MappedApiError | null>(null);

async function makeDefault(policy: SlaPolicy): Promise<void> {
    defaultError.value = null;

    try {
        await api.sla.setDefault(policy.id);
        await crud.load();
    } catch (caught) {
        defaultError.value = mapApiError(caught);
    }
}

async function openImport(): Promise<void> {
    isImportOpen.value = true;

    await templates.load();
}

async function runImport(): Promise<void> {
    const imported = await templates.importSelected();

    if (imported) {
        isImportOpen.value = false;
    }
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
        :title="$t('sla.admin.title')"
        :subtitle="$t('sla.admin.subtitle')"
        :is-loading="crud.isLoading.value"
        :is-empty="crud.items.value.length === 0"
        :error="crud.error.value"
        :can-create="canManage"
        :create-label="$t('sla.admin.new')"
        :meta="crud.meta.value"
        @create="crud.openCreate"
        @search="crud.applySearch"
        @page="crud.goToPage"
    >
        <template #actions>
            <BaseButton
                v-if="canManage"
                data-test="import-open"
                variant="outline"
                icon="tabler:download"
                @click="openImport"
            >
                {{ $t('sla.admin.import') }}
            </BaseButton>
        </template>

        <template #notice>
            <ErrorNotice :error="defaultError" />
        </template>

        <table class="w-full text-sm">
            <caption class="sr-only">
                {{ $t('sla.admin.title') }}
            </caption>
            <thead class="app-table-head">
                <tr>
                    <th scope="col" class="px-4 py-3">{{ $t('sla.admin.fields.name') }}</th>
                    <th scope="col" class="hidden px-4 py-3 sm:table-cell">{{ $t('sla.admin.fields.priority') }}</th>
                    <th scope="col" class="px-4 py-3">{{ $t('sla.admin.fields.firstResponse') }}</th>
                    <th scope="col" class="px-4 py-3">{{ $t('sla.admin.fields.resolution') }}</th>
                    <th v-if="canManage" scope="col" class="px-4 py-3 text-right">{{ $t('common.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="policy in crud.items.value" :key="policy.id" data-test="row">
                    <td class="px-4 py-3">
                        <p class="font-medium">
                            {{ policy.name }}
                            <span
                                v-if="policy.is_default"
                                data-test="default-badge"
                                class="ml-1 rounded-full bg-blue-100 px-2 py-0.5 text-xs font-medium text-blue-800"
                            >
                                {{ $t('common.default') }}
                            </span>
                            <span
                                v-if="!policy.is_active"
                                class="ml-1 rounded-full bg-slate-200 px-2 py-0.5 text-xs font-medium text-slate-700"
                            >
                                {{ $t('common.inactive') }}
                            </span>
                        </p>
                        <p v-if="policy.criteria" class="line-clamp-2 text-xs text-slate-500">{{ policy.criteria }}</p>
                    </td>
                    <td class="hidden px-4 py-3 sm:table-cell">
                        <span v-if="policy.priority">{{ $t(`ticket.priority.${policy.priority}`) }}</span>
                    </td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ formatMinutes(policy.first_response_minutes) }}</td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ formatMinutes(policy.resolution_minutes) }}</td>
                    <td v-if="canManage" class="px-4 py-3 text-right whitespace-nowrap">
                        <button
                            v-if="!policy.is_default && policy.is_active"
                            type="button"
                            data-test="make-default"
                            class="rounded p-1.5 text-blue-700 hover:bg-blue-50 dark:hover:bg-blue-950/30"
                            :aria-label="$t('sla.admin.makeDefault', { name: policy.name })"
                            @click="makeDefault(policy)"
                        >
                            <iconify-icon icon="tabler:star" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                        </button>
                        <button
                            type="button"
                            data-test="edit"
                            class="rounded p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                            :aria-label="$t('common.editItem', { name: policy.name })"
                            @click="crud.openEdit(policy)"
                        >
                            <iconify-icon icon="tabler:pencil" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                        </button>
                        <button
                            type="button"
                            data-test="delete"
                            class="rounded p-1.5 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30"
                            :aria-label="$t('common.deleteItem', { name: policy.name })"
                            @click="toDelete = policy"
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
                :title="crud.editing.value ? $t('sla.admin.edit') : $t('sla.admin.new')"
                @close="crud.closeForm"
            >
                <form class="space-y-3" novalidate @submit.prevent="crud.save">
                    <AppField id="s-name" :label="$t('sla.admin.fields.name')" :error="formErrors.name" required>
                        <template #default="{ invalid }">
                            <input
                                id="s-name"
                                v-model="form.name"
                                class="app-input"
                                :aria-invalid="invalid"
                                maxlength="255"
                            />
                        </template>
                    </AppField>
                    <AppField id="s-criteria" :label="$t('sla.admin.fields.criteria')" :error="formErrors.criteria">
                        <template #default="{ invalid }">
                            <textarea
                                id="s-criteria"
                                v-model="form.criteria"
                                rows="2"
                                class="app-input"
                                :aria-invalid="invalid"
                            ></textarea>
                        </template>
                    </AppField>
                    <AppField id="s-priority" :label="$t('sla.admin.fields.priority')" :error="formErrors.priority">
                        <template #default="{ invalid }">
                            <select id="s-priority" v-model="form.priority" class="app-input" :aria-invalid="invalid">
                                <option value="">{{ $t('sla.admin.anyPriority') }}</option>
                                <option v-for="priority in TICKET_PRIORITIES" :key="priority" :value="priority">
                                    {{ $t(`ticket.priority.${priority}`) }}
                                </option>
                            </select>
                        </template>
                    </AppField>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <AppField
                            id="s-first"
                            :label="$t('sla.admin.fields.firstResponseMinutes')"
                            :error="formErrors.first_response_minutes"
                            required
                        >
                            <template #default="{ invalid }">
                                <input
                                    id="s-first"
                                    v-model="form.first_response_minutes"
                                    type="text"
                                    inputmode="numeric"
                                    class="app-input"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </AppField>
                        <AppField
                            id="s-resolution"
                            :label="$t('sla.admin.fields.resolutionMinutes')"
                            :error="formErrors.resolution_minutes"
                            required
                        >
                            <template #default="{ invalid }">
                                <input
                                    id="s-resolution"
                                    v-model="form.resolution_minutes"
                                    type="text"
                                    inputmode="numeric"
                                    class="app-input"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </AppField>
                    </div>
                    <div class="flex flex-wrap gap-4 text-sm">
                        <label class="flex items-center gap-2">
                            <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-slate-300" />
                            {{ $t('common.active') }}
                        </label>
                        <label class="flex items-center gap-2">
                            <input v-model="form.is_default" type="checkbox" class="h-4 w-4 rounded border-slate-300" />
                            {{ $t('sla.admin.fields.isDefault') }}
                        </label>
                    </div>
                    <FormModalFooter
                        :is-saving="crud.isSaving.value"
                        :error="crud.formError.value"
                        @cancel="crud.closeForm"
                    />
                </form>
            </AppModal>

            <AppModal :open="isImportOpen" :title="$t('sla.admin.importTitle')" @close="isImportOpen = false">
                <p class="text-sm text-slate-600 dark:text-slate-300">{{ $t('sla.admin.importHint') }}</p>
                <p v-if="templates.isLoading.value" role="status" class="py-4 text-sm text-slate-500">
                    {{ $t('common.loading') }}
                </p>
                <ul class="mt-3 space-y-2">
                    <li
                        v-for="template in templates.templates.value"
                        :key="template.key"
                        data-test="template"
                        class="rounded-lg border border-slate-200 p-3 dark:border-slate-700"
                    >
                        <label class="flex items-start gap-2">
                            <input
                                type="checkbox"
                                class="mt-1 h-4 w-4 rounded border-slate-300"
                                :checked="templates.selected.value.includes(template.key)"
                                :data-test="`template-${template.key}`"
                                @change="templates.toggle(template.key)"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm font-medium">{{ template.name }}</span>
                                <span class="block text-xs text-slate-500">{{ template.criteria }}</span>
                                <span class="mt-1 block text-xs text-slate-600 dark:text-slate-300">
                                    {{
                                        $t('sla.admin.templateTargets', {
                                            first: formatMinutes(template.first_response_minutes),
                                            resolution: formatMinutes(template.resolution_minutes),
                                        })
                                    }}
                                </span>
                            </span>
                        </label>
                        <label
                            v-if="templates.selected.value.includes(template.key)"
                            class="mt-2 ml-6 flex items-center gap-2 text-xs"
                        >
                            <input
                                type="checkbox"
                                class="h-4 w-4 rounded border-slate-300"
                                :checked="templates.defaultKey.value === template.key"
                                :data-test="`template-default-${template.key}`"
                                @change="templates.setDefault(template.key)"
                            />
                            {{ $t('sla.admin.fields.isDefault') }}
                        </label>
                    </li>
                </ul>
                <div class="mt-4 space-y-3">
                    <ErrorNotice :error="templates.error.value" />
                    <div class="flex justify-end gap-2">
                        <BaseButton variant="outline" @click="isImportOpen = false">
                            {{ $t('common.cancel') }}
                        </BaseButton>
                        <BaseButton
                            data-test="import-confirm"
                            :loading="templates.isImporting.value"
                            :disabled="templates.selected.value.length === 0"
                            @click="runImport"
                        >
                            {{ $t('sla.admin.importConfirm') }}
                        </BaseButton>
                    </div>
                </div>
            </AppModal>

            <ConfirmDialog
                :open="toDelete !== null"
                :title="$t('common.deleteTitle')"
                :message="$t('sla.admin.deleteMessage', { name: toDelete?.name ?? '' })"
                :confirm-label="$t('common.delete')"
                @confirm="confirmDelete"
                @cancel="toDelete = null"
            />
        </template>
    </AdminPageShell>
</template>
