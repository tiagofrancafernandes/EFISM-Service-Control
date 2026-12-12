<script setup lang="ts">
import { computed } from 'vue';
import { parseArticleContent, type InlineNode } from '../utils/articleContent';

interface Props {
    content: string;
}

const props = defineProps<Props>();

const blocks = computed(() => parseArticleContent(props.content));

function isLink(node: InlineNode): node is Extract<InlineNode, { type: 'link' }> {
    return node.type === 'link';
}
</script>

<template>
    <div class="article-body space-y-4 text-base leading-7 text-slate-800" data-test="article-body">
        <template v-for="(block, index) in blocks" :key="index">
            <component :is="`h${block.level}`" v-if="block.type === 'heading'" class="mt-8 text-xl font-semibold">
                <template v-for="(node, nodeIndex) in block.inlines" :key="nodeIndex">{{ node.text }}</template>
            </component>

            <p v-else-if="block.type === 'paragraph'">
                <template v-for="(node, nodeIndex) in block.inlines" :key="nodeIndex">
                    <a
                        v-if="isLink(node)"
                        :href="node.href"
                        rel="noopener noreferrer nofollow"
                        target="_blank"
                        class="focus-ring text-blue-800 underline"
                    >
                        {{ node.text }}
                    </a>
                    <strong v-else-if="node.type === 'bold'">{{ node.text }}</strong>
                    <code v-else-if="node.type === 'code'" class="rounded bg-slate-100 px-1.5 py-0.5 text-sm">
                        {{ node.text }}
                    </code>
                    <template v-else>{{ node.text }}</template>
                </template>
            </p>

            <component
                :is="block.ordered ? 'ol' : 'ul'"
                v-else-if="block.type === 'list'"
                :class="['space-y-1.5 pl-6', { 'list-decimal': block.ordered, 'list-disc': !block.ordered }]"
            >
                <li v-for="(item, itemIndex) in block.items" :key="itemIndex">
                    <template v-for="(node, nodeIndex) in item" :key="nodeIndex">
                        <a
                            v-if="isLink(node)"
                            :href="node.href"
                            rel="noopener noreferrer nofollow"
                            target="_blank"
                            class="focus-ring text-blue-800 underline"
                        >
                            {{ node.text }}
                        </a>
                        <strong v-else-if="node.type === 'bold'">{{ node.text }}</strong>
                        <code v-else-if="node.type === 'code'" class="rounded bg-slate-100 px-1.5 py-0.5 text-sm">
                            {{ node.text }}
                        </code>
                        <template v-else>{{ node.text }}</template>
                    </template>
                </li>
            </component>

            <pre
                v-else
                class="overflow-x-auto rounded-lg bg-slate-900 p-4 text-sm text-slate-100"
            ><code>{{ block.text }}</code></pre>
        </template>
    </div>
</template>
