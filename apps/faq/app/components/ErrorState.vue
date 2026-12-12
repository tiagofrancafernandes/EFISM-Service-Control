<script setup lang="ts">
import { computed } from 'vue';
import StateBlock from './StateBlock.vue';
import type { FaqApiError } from '../utils/faqTypes';

interface Props {
    error: FaqApiError;
}

const props = defineProps<Props>();

const emit = defineEmits<{
    (event: 'retry'): void;
}>();

const isTenantMissing = computed(() => props.error.kind === 'tenantNotFound');

const titleKey = computed(() => {
    if (isTenantMissing.value) {
        return 'state.tenantNotFoundTitle';
    }

    return 'state.errorTitle';
});

const hintKey = computed(() => {
    const keys: Record<string, string> = {
        tenantNotFound: 'state.tenantNotFoundHint',
        validation: 'state.validationHint',
        network: 'state.networkHint',
    };

    return keys[props.error.kind] ?? 'state.serverHint';
});
</script>

<template>
    <StateBlock
        variant="error"
        :title="$t(titleKey)"
        :hint="$t(hintKey)"
        :retry-label="isTenantMissing ? '' : $t('state.retry')"
        @retry="emit('retry')"
    />
</template>
