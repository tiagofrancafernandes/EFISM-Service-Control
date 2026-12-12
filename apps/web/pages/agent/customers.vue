<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useAuthSession, useSubscription } from '@saas/ui';
import AdminPageShell from '../../components/admin/AdminPageShell.vue';
import FormModalFooter from '../../components/admin/FormModalFooter.vue';
import AppField from '../../components/AppField.vue';
import AppModal from '../../components/AppModal.vue';
import ConfirmDialog from '../../components/ConfirmDialog.vue';
import { useAdminApi } from '../../composables/useAdminApi';
import { useCustomersAdmin } from '../../composables/useAdminResources';
import type { Customer } from '../../types/api';

definePageMeta({ layout: 'agent' });

const { hasPermission } = useAuthSession();
const subscription = useSubscription();
const crud = useCustomersAdmin(useAdminApi());
const { form, formErrors } = crud;

const canManage = computed(() => hasPermission('customers.manage') && !subscription.isReadOnly.value);
const toDelete = ref<Customer | null>(null);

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
        :title="$t('customers.title')"
        :subtitle="$t('customers.subtitle')"
        :is-loading="crud.isLoading.value"
        :is-empty="crud.items.value.length === 0"
        :error="crud.error.value"
        :can-create="canManage"
        :create-label="$t('customers.new')"
        :meta="crud.meta.value"
        @create="crud.openCreate"
        @search="crud.applySearch"
        @page="crud.goToPage"
    >
        <table class="w-full text-sm">
            <caption class="sr-only">
                {{ $t('customers.title') }}
            </caption>
            <thead class="app-table-head">
                <tr>
                    <th scope="col" class="px-4 py-3">{{ $t('customers.fields.name') }}</th>
                    <th scope="col" class="hidden px-4 py-3 md:table-cell">{{ $t('customers.fields.contact') }}</th>
                    <th scope="col" class="hidden px-4 py-3 lg:table-cell">{{ $t('customers.fields.city') }}</th>
                    <th scope="col" class="px-4 py-3">{{ $t('common.status') }}</th>
                    <th v-if="canManage" scope="col" class="px-4 py-3 text-right">{{ $t('common.actions') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="customer in crud.items.value" :key="customer.id" data-test="row">
                    <td class="px-4 py-3">
                        <p class="font-medium">{{ customer.name }}</p>
                        <p class="text-xs text-slate-500">{{ customer.document }}</p>
                    </td>
                    <td class="hidden px-4 py-3 md:table-cell">
                        <p>{{ customer.contact_name }}</p>
                        <p class="text-xs text-slate-500">{{ customer.email }} {{ customer.phone }}</p>
                    </td>
                    <td class="hidden px-4 py-3 lg:table-cell">
                        {{ customer.address.city }}
                        <span v-if="customer.address.state">/ {{ customer.address.state }}</span>
                    </td>
                    <td class="px-4 py-3">
                        <span
                            :class="[
                                'rounded-full px-2 py-0.5 text-xs font-medium',
                                {
                                    'bg-emerald-100 text-emerald-800': customer.is_active,
                                    'bg-slate-200 text-slate-700': !customer.is_active,
                                },
                            ]"
                        >
                            {{ customer.is_active ? $t('common.active') : $t('common.inactive') }}
                        </span>
                    </td>
                    <td v-if="canManage" class="px-4 py-3 text-right whitespace-nowrap">
                        <button
                            type="button"
                            data-test="edit"
                            class="rounded p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                            :aria-label="$t('common.editItem', { name: customer.name })"
                            @click="crud.openEdit(customer)"
                        >
                            <iconify-icon icon="tabler:pencil" class="h-4 w-4" aria-hidden="true"></iconify-icon>
                        </button>
                        <button
                            type="button"
                            data-test="delete"
                            class="rounded p-1.5 text-red-600 hover:bg-red-50 dark:hover:bg-red-950/30"
                            :aria-label="$t('common.deleteItem', { name: customer.name })"
                            @click="toDelete = customer"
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
                :title="crud.editing.value ? $t('customers.edit') : $t('customers.new')"
                @close="crud.closeForm"
            >
                <form class="space-y-3" novalidate @submit.prevent="crud.save">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <AppField
                                id="c-name"
                                :label="$t('customers.fields.name')"
                                :error="formErrors.name"
                                required
                            >
                                <template #default="{ invalid }">
                                    <input
                                        id="c-name"
                                        v-model="form.name"
                                        class="app-input"
                                        :aria-invalid="invalid"
                                        maxlength="255"
                                    />
                                </template>
                            </AppField>
                        </div>
                        <AppField
                            id="c-document"
                            :label="$t('customers.fields.document')"
                            :error="formErrors.document"
                            :hint="$t('customers.hints.document')"
                        >
                            <template #default="{ invalid }">
                                <input
                                    id="c-document"
                                    v-model="form.document"
                                    class="app-input"
                                    :aria-invalid="invalid"
                                    inputmode="numeric"
                                />
                            </template>
                        </AppField>
                        <AppField
                            id="c-contact"
                            :label="$t('customers.fields.contact')"
                            :error="formErrors.contact_name"
                        >
                            <template #default="{ invalid }">
                                <input
                                    id="c-contact"
                                    v-model="form.contact_name"
                                    class="app-input"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </AppField>
                        <AppField id="c-email" :label="$t('customers.fields.email')" :error="formErrors.email">
                            <template #default="{ invalid }">
                                <input
                                    id="c-email"
                                    v-model="form.email"
                                    type="email"
                                    class="app-input"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </AppField>
                        <AppField id="c-phone" :label="$t('customers.fields.phone')" :error="formErrors.phone">
                            <template #default="{ invalid }">
                                <input
                                    id="c-phone"
                                    v-model="form.phone"
                                    type="tel"
                                    class="app-input"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </AppField>
                        <AppField
                            id="c-street"
                            :label="$t('customers.fields.street')"
                            :error="formErrors.address_street"
                        >
                            <template #default="{ invalid }">
                                <input
                                    id="c-street"
                                    v-model="form.address_street"
                                    class="app-input"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </AppField>
                        <AppField
                            id="c-number"
                            :label="$t('customers.fields.number')"
                            :error="formErrors.address_number"
                        >
                            <template #default="{ invalid }">
                                <input
                                    id="c-number"
                                    v-model="form.address_number"
                                    class="app-input"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </AppField>
                        <AppField
                            id="c-district"
                            :label="$t('customers.fields.district')"
                            :error="formErrors.address_district"
                        >
                            <template #default="{ invalid }">
                                <input
                                    id="c-district"
                                    v-model="form.address_district"
                                    class="app-input"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </AppField>
                        <AppField id="c-city" :label="$t('customers.fields.city')" :error="formErrors.address_city">
                            <template #default="{ invalid }">
                                <input
                                    id="c-city"
                                    v-model="form.address_city"
                                    class="app-input"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </AppField>
                        <AppField id="c-state" :label="$t('customers.fields.state')" :error="formErrors.address_state">
                            <template #default="{ invalid }">
                                <input
                                    id="c-state"
                                    v-model="form.address_state"
                                    class="app-input"
                                    maxlength="2"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </AppField>
                        <AppField
                            id="c-zip"
                            :label="$t('customers.fields.zipcode')"
                            :error="formErrors.address_zipcode"
                        >
                            <template #default="{ invalid }">
                                <input
                                    id="c-zip"
                                    v-model="form.address_zipcode"
                                    class="app-input"
                                    :aria-invalid="invalid"
                                />
                            </template>
                        </AppField>
                    </div>
                    <label class="flex items-center gap-2 text-sm">
                        <input v-model="form.is_active" type="checkbox" class="h-4 w-4 rounded border-slate-300" />
                        {{ $t('common.active') }}
                    </label>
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
                :message="$t('customers.deleteMessage', { name: toDelete?.name ?? '' })"
                :confirm-label="$t('common.delete')"
                @confirm="confirmDelete"
                @cancel="toDelete = null"
            />
        </template>
    </AdminPageShell>
</template>
