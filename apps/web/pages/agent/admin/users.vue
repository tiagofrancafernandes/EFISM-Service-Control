<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useSubscription } from '@saas/ui';
import AdminPageShell from '../../../components/admin/AdminPageShell.vue';
import FormModalFooter from '../../../components/admin/FormModalFooter.vue';
import AppField from '../../../components/AppField.vue';
import AppModal from '../../../components/AppModal.vue';
import ConfirmDialog from '../../../components/ConfirmDialog.vue';
import { useAdminApi } from '../../../composables/useAdminApi';
import { useUsersAdmin } from '../../../composables/useAdminResources';
import type { Customer, Department, TenantUser } from '../../../types/api';

definePageMeta({ layout: 'agent' });

const ROLES = ['admin', 'agent', 'technician', 'client'];

const api = useAdminApi();
const crud = useUsersAdmin(api);
const { form, formErrors } = crud;

const subscription = useSubscription();
const canManage = computed(() => !subscription.isReadOnly.value);
const departments = ref<Department[]>([]);
const customers = ref<Customer[]>([]);
const toDelete = ref<TenantUser | null>(null);

async function loadLookups(): Promise<void> {
    const [departmentsResult, customersResult] = await Promise.allSettled([
        api.departments.list({ per_page: 100 }),
        api.customers.list({ per_page: 100 }),
    ]);

    if (departmentsResult.status === 'fulfilled') {
        departments.value = departmentsResult.value.data;
    }

    if (customersResult.status === 'fulfilled') {
        customers.value = customersResult.value.data;
    }
}

function toggleDepartment(id: number): void {
    if (form.value.department_ids.includes(id)) {
        form.value.department_ids = form.value.department_ids.filter((item) => item !== id);

        return;
    }

    form.value.department_ids = [...form.value.department_ids, id];
}

function departmentNames(user: TenantUser): string {
    return departments.value
        .filter((department) => user.department_ids.includes(department.id))
        .map((department) => department.name)
        .join(', ');
}

async function confirmDelete(): Promise<void> {
    if (toDelete.value !== null) {
        await crud.remove(toDelete.value);
    }

    toDelete.value = null;
}

onMounted(async () => {
    await Promise.all([crud.load(), loadLookups()]);
});
</script>

<template>
    <AdminPageShell
        :title="$t('users.title')"
        :subtitle="$t('users.subtitle')"
        :is-loading="crud.isLoading.value"
        :is-empty="crud.items.value.length === 0"
        :error="crud.error.value"
        :can-create="canManage"
        :create-label="$t('users.new')"
        :searchable="false"
        @create="crud.openCreate"
    >
        <table class="w-full text-sm">
            <caption class="sr-only">
                {{ $t('users.title') }}
            </caption>
            <thead class="app-table-head">
                <tr>
                    <th scope="col" class="px-4 py-3">{{ $t('users.fields.name') }}</th>
                    <th scope="col" class="px-4 py-3">{{ $t('users.fields.role') }}</th>
                    <th scope="col" class="hidden px-4 py-3 md:table-cell">{{ $t('users.fields.departments') }}</th>
                    <th v-if="canManage" scope="col" class="px-4 py-3 text-right">{{ $t('common.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="member in crud.items.value" :key="member.id" data-test="row">
                    <td class="px-4 py-3">
                        <p class="font-medium">{{ member.name }}</p>
                        <p class="text-xs text-slate-500">{{ member.email }}</p>
                    </td>
                    <td class="px-4 py-3">
                        <span v-for="role in member.roles" :key="role" class="text-xs font-medium">
                            {{ $t(`roles.${role}`) }}
                        </span>
                    </td>
                    <td class="hidden px-4 py-3 text-slate-600 md:table-cell">{{ departmentNames(member) }}</td>
                    <td v-if="canManage" class="px-4 py-3 text-right whitespace-nowrap">
                        <button
                            type="button"
                            data-test="edit"
                            class="rounded p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                            :aria-label="$t('common.editItem', { name: member.name })"
                            @click="crud.openEdit(member)"
                        >
                            <iconify-icon icon="tabler:pencil" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                        </button>
                        <button
                            type="button"
                            data-test="delete"
                            class="rounded p-1.5 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30"
                            :aria-label="$t('common.deleteItem', { name: member.name })"
                            @click="toDelete = member"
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
                :title="crud.editing.value ? $t('users.edit') : $t('users.new')"
                @close="crud.closeForm"
            >
                <form class="space-y-3" novalidate @submit.prevent="crud.save">
                    <AppField id="u-name" :label="$t('users.fields.name')" :error="formErrors.name" required>
                        <template #default="{ invalid }">
                            <input
                                id="u-name"
                                v-model="form.name"
                                class="app-input"
                                :aria-invalid="invalid"
                                maxlength="255"
                            />
                        </template>
                    </AppField>
                    <AppField id="u-email" :label="$t('users.fields.email')" :error="formErrors.email" required>
                        <template #default="{ invalid }">
                            <input
                                id="u-email"
                                v-model="form.email"
                                type="email"
                                class="app-input"
                                :aria-invalid="invalid"
                            />
                        </template>
                    </AppField>
                    <AppField
                        id="u-password"
                        :label="$t('users.fields.password')"
                        :error="formErrors.password"
                        :hint="crud.editing.value ? $t('users.hints.passwordEdit') : $t('users.hints.password')"
                        :required="!crud.editing.value"
                    >
                        <template #default="{ invalid }">
                            <input
                                id="u-password"
                                v-model="form.password"
                                type="password"
                                autocomplete="new-password"
                                class="app-input"
                                :aria-invalid="invalid"
                            />
                        </template>
                    </AppField>
                    <AppField id="u-role" :label="$t('users.fields.role')" :error="formErrors.role" required>
                        <template #default="{ invalid }">
                            <select id="u-role" v-model="form.role" class="app-input" :aria-invalid="invalid">
                                <option v-for="role in ROLES" :key="role" :value="role">
                                    {{ $t(`roles.${role}`) }}
                                </option>
                            </select>
                        </template>
                    </AppField>
                    <AppField
                        v-if="form.role === 'client'"
                        id="u-customer"
                        :label="$t('users.fields.customer')"
                        :error="formErrors.customer_id"
                        required
                    >
                        <template #default="{ invalid }">
                            <select
                                id="u-customer"
                                v-model="form.customer_id"
                                class="app-input"
                                :aria-invalid="invalid"
                            >
                                <option value="">{{ $t('common.select') }}</option>
                                <option v-for="customer in customers" :key="customer.id" :value="String(customer.id)">
                                    {{ customer.name }}
                                </option>
                            </select>
                        </template>
                    </AppField>
                    <fieldset v-if="form.role !== 'client'">
                        <legend class="text-sm font-medium text-slate-700 dark:text-slate-200">
                            {{ $t('users.fields.departments') }}
                        </legend>
                        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                            <label
                                v-for="department in departments"
                                :key="department.id"
                                class="flex items-center gap-2 text-sm"
                            >
                                <input
                                    type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300"
                                    :checked="form.department_ids.includes(department.id)"
                                    @change="toggleDepartment(department.id)"
                                />
                                {{ department.name }}
                            </label>
                        </div>
                    </fieldset>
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
                :message="$t('users.deleteMessage', { name: toDelete?.name ?? '' })"
                :confirm-label="$t('common.delete')"
                @confirm="confirmDelete"
                @cancel="toDelete = null"
            />
        </template>
    </AdminPageShell>
</template>
