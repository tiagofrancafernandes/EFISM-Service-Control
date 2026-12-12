<script setup lang="ts">
import { BaseButton } from '@saas/ui';
import AppModal from './AppModal.vue';

interface Props {
    open: boolean;
    title: string;
    message: string;
    confirmLabel: string;
    isBusy?: boolean;
}

withDefaults(defineProps<Props>(), {
    isBusy: false,
});

const emit = defineEmits<{
    (e: 'confirm'): void;
    (e: 'cancel'): void;
}>();
</script>

<template>
    <AppModal :open="open" :title="title" @close="emit('cancel')">
        <p class="text-sm text-slate-700 dark:text-slate-200">{{ message }}</p>
        <div class="mt-4 flex justify-end gap-2">
            <BaseButton variant="outline" @click="emit('cancel')">{{ $t('common.cancel') }}</BaseButton>
            <BaseButton variant="danger" data-test="confirm-delete" :loading="isBusy" @click="emit('confirm')">
                {{ confirmLabel }}
            </BaseButton>
        </div>
    </AppModal>
</template>
