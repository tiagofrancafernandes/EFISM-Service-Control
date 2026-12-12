<script setup lang="ts">
import { BaseButton } from '@saas/ui';
import type { MappedApiError } from '../../utils/apiError';
import ErrorNotice from '../ErrorNotice.vue';

interface Props {
    isSaving: boolean;
    error: MappedApiError | null;
}

defineProps<Props>();

const emit = defineEmits<{
    (e: 'cancel'): void;
}>();
</script>

<template>
    <div class="mt-4 space-y-3">
        <ErrorNotice :error="error" />
        <div class="flex justify-end gap-2">
            <BaseButton variant="outline" @click="emit('cancel')">{{ $t('common.cancel') }}</BaseButton>
            <BaseButton type="submit" :loading="isSaving" data-test="save">{{ $t('common.save') }}</BaseButton>
        </div>
    </div>
</template>
