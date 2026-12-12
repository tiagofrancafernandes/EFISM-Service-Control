<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

interface Props {
    id: string;
    label: string;
    error?: string | null;
    hint?: string;
    required?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    error: null,
    hint: '',
    required: false,
});

const { t, te } = useI18n();

// Errors are either i18n keys (client validation) or messages already translated by the API.
const errorText = computed(() => {
    if (props.error === null || props.error === undefined || props.error === '') {
        return '';
    }

    return te(props.error) ? t(props.error) : props.error;
});
</script>

<template>
    <div class="space-y-1">
        <label :for="id" class="block text-sm font-medium text-slate-700 dark:text-slate-200">
            {{ label }}
            <span v-if="required" class="text-red-500" aria-hidden="true">*</span>
        </label>
        <slot :invalid="errorText !== ''" :described-by="errorText !== '' ? `${id}-error` : undefined" />
        <p v-if="hint && errorText === ''" class="text-xs text-slate-500">{{ hint }}</p>
        <p v-if="errorText !== ''" :id="`${id}-error`" role="alert" class="text-xs text-red-600">{{ errorText }}</p>
    </div>
</template>
