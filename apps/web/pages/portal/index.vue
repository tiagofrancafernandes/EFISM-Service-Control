<script setup lang="ts">
definePageMeta({ layout: 'client' });
</script>

<template>
    <section>
        <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $t('home.client.title') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ $t('home.client.subtitle') }}</p>
    </section>
</template>
