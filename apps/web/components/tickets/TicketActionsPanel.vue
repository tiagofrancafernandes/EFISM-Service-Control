<script setup lang="ts">
import { ref } from 'vue';
import { BaseButton } from '@saas/ui';
import type { TenantUser, Ticket, TicketStatus } from '../../types/api';
import type { TicketCapabilities } from '../../utils/ticketCapabilities';
import type { MappedApiError } from '../../utils/apiError';
import AppModal from '../AppModal.vue';
import ErrorNotice from '../ErrorNotice.vue';

interface Props {
    ticket: Ticket;
    capabilities: TicketCapabilities;
    staff: TenantUser[];
    currentUserId: number | null;
    isBusy: boolean;
    error: MappedApiError | null;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (e: 'changeStatus', status: TicketStatus): void;
    (e: 'assign', assigneeId: number | null): void;
    (e: 'convert', justification: string | undefined): void;
}>();

const nextStatus = ref('');
const isConvertOpen = ref(false);
const justification = ref('');

function applyStatus(): void {
    if (nextStatus.value === '') {
        return;
    }

    emit('changeStatus', nextStatus.value as TicketStatus);

    nextStatus.value = '';
}

function onAssignSelect(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;

    emit('assign', value === '' ? null : Number(value));
}

function confirmConvert(): void {
    const text = justification.value.trim();

    isConvertOpen.value = false;
    justification.value = '';

    emit('convert', text === '' ? undefined : text);
}
</script>

<template>
    <section class="app-card space-y-4 p-4" :aria-label="$t('actions.heading')">
        <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $t('actions.heading') }}</h2>

        <ErrorNotice :error="error" />

        <div v-if="capabilities.canChangeStatus" data-test="status-control" class="space-y-1">
            <label for="next-status" class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                {{ $t('actions.changeStatus') }}
            </label>
            <div class="flex gap-2">
                <select id="next-status" v-model="nextStatus" class="app-input" :disabled="isBusy">
                    <option value="" disabled>{{ $t('actions.selectStatus') }}</option>
                    <option v-for="status in ticket.allowed_transitions" :key="status" :value="status">
                        {{ $t(`ticket.status.${status}`) }}
                    </option>
                </select>
                <BaseButton
                    data-test="status-apply"
                    variant="secondary"
                    :disabled="nextStatus === '' || isBusy"
                    @click="applyStatus"
                >
                    {{ $t('actions.apply') }}
                </BaseButton>
            </div>
        </div>

        <div v-if="capabilities.canAssign" data-test="assign-control" class="space-y-1">
            <label for="assignee" class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                {{ $t('actions.assignee') }}
            </label>
            <select
                v-if="capabilities.canPickAnyAssignee"
                id="assignee"
                class="app-input"
                :value="ticket.assignee_id === null ? '' : String(ticket.assignee_id)"
                :disabled="isBusy"
                @change="onAssignSelect"
            >
                <option value="">{{ $t('actions.unassigned') }}</option>
                <option v-for="member in staff" :key="member.id" :value="String(member.id)">
                    {{ member.name }}
                </option>
            </select>
            <div v-else id="assignee" class="flex flex-wrap items-center gap-2">
                <span class="text-sm text-slate-700 dark:text-slate-200">
                    {{ ticket.assignee?.name ?? $t('actions.unassigned') }}
                </span>
                <BaseButton
                    v-if="currentUserId !== null && ticket.assignee_id !== currentUserId"
                    data-test="assign-me"
                    variant="outline"
                    icon="tabler:user-plus"
                    :disabled="isBusy"
                    @click="emit('assign', currentUserId)"
                >
                    {{ $t('actions.assignToMe') }}
                </BaseButton>
                <BaseButton
                    v-if="ticket.assignee_id !== null"
                    data-test="unassign"
                    variant="outline"
                    icon="tabler:user-minus"
                    :disabled="isBusy"
                    @click="emit('assign', null)"
                >
                    {{ $t('actions.unassign') }}
                </BaseButton>
            </div>
        </div>
        <p v-else class="text-sm text-slate-600 dark:text-slate-300">
            <span class="font-medium">{{ $t('actions.assignee') }}:</span>
            {{ ticket.assignee?.name ?? $t('actions.unassigned') }}
        </p>

        <BaseButton
            v-if="capabilities.canConvertToServiceOrder"
            data-test="convert"
            variant="outline"
            icon="tabler:tool"
            :disabled="isBusy"
            @click="isConvertOpen = true"
        >
            {{ $t('actions.convert') }}
        </BaseButton>

        <AppModal :open="isConvertOpen" :title="$t('actions.convertTitle')" @close="isConvertOpen = false">
            <p class="text-sm text-slate-700 dark:text-slate-200">
                {{ $t('actions.convertBody', { protocol: props.ticket.protocol }) }}
            </p>
            <div class="mt-3 space-y-1">
                <label for="convert-justification" class="block text-xs font-medium text-slate-600 dark:text-slate-300">
                    {{ $t('actions.justification') }}
                </label>
                <textarea
                    id="convert-justification"
                    v-model="justification"
                    rows="3"
                    maxlength="2000"
                    class="app-input"
                    :placeholder="$t('actions.justificationHint')"
                ></textarea>
            </div>
            <div class="mt-4 flex justify-end gap-2">
                <BaseButton variant="outline" @click="isConvertOpen = false">{{ $t('common.cancel') }}</BaseButton>
                <BaseButton data-test="convert-confirm" icon="tabler:tool" @click="confirmConvert">
                    {{ $t('actions.convertConfirm') }}
                </BaseButton>
            </div>
        </AppModal>
    </section>
</template>
