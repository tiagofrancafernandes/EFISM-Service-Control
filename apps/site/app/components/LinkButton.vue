<script setup lang="ts">
interface Props {
    href: string;
    variant?: 'primary' | 'secondary' | 'outline' | 'outlineLight';
    icon?: string;
    iconPosition?: 'left' | 'right';
    block?: boolean;
}

withDefaults(defineProps<Props>(), {
    variant: 'primary',
    icon: '',
    iconPosition: 'left',
    block: false,
});
</script>

<template>
    <a
        :href="href"
        :class="[
            'inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2',
            {
                'w-full': block,
                'bg-blue-700 text-white hover:bg-blue-800 focus-visible:ring-blue-500': variant === 'primary',
                'bg-white text-slate-900 hover:bg-slate-100 focus-visible:ring-white': variant === 'secondary',
                'border border-slate-300 text-slate-800 hover:bg-slate-100 focus-visible:ring-slate-500':
                    variant === 'outline',
                'border border-white/30 text-white hover:bg-white/10 focus-visible:ring-white':
                    variant === 'outlineLight',
            },
        ]"
    >
        <iconify-icon v-if="icon && iconPosition === 'left'" :icon="icon" class="h-4 w-4 text-base"></iconify-icon>
        <span><slot /></span>
        <iconify-icon v-if="icon && iconPosition === 'right'" :icon="icon" class="h-4 w-4 text-base"></iconify-icon>
    </a>
</template>
