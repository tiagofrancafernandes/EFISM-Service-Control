# `@saas/ui` — UI Components Documentation

Shared Vue 3 / Nuxt 4 UI component library located in `packages/ui/src/components/`.

## Installation & Import

All Nuxt applications in `apps/*` can import components directly from `@saas/ui`:

```vue
<script setup lang="ts">
import {
    UiBadge,
    UiButton,
    UiCard,
    UiConfirmModal,
    UiInput,
    UiModal,
    UiSelect,
    UiTypeaheadSelect,
} from '@saas/ui';
</script>
```

---

## Components

### `UiButton`
Primary action button with variants and loading state.

```vue
<UiButton variant="primary" size="md" :loading="isSaving" @click="handleSave">
    Save Changes
</UiButton>
```

### `UiBadge`
Status or category pill badge.

```vue
<UiBadge variant="success">Active</UiBadge>
<UiBadge variant="warning">Pending</UiBadge>
<UiBadge variant="danger">Overdue</UiBadge>
```

### `UiCard`
Container card with optional header/footer slots.

```vue
<UiCard>
    <template #header>
        <h3 class="text-sm font-semibold">Ticket Details</h3>
    </template>
    <p class="text-sm text-slate-600">Content goes here.</p>
</UiCard>
```

### `UiInput`
Text input with `v-model`, label, placeholder, and error state.

```vue
<UiInput
    v-model="form.title"
    label="Title"
    placeholder="Enter ticket title"
    :error="errors.title"
/>
```

### `UiSelect`
Native/styled select dropdown with `v-model` and `options`.

```vue
<UiSelect
    v-model="form.priority"
    label="Priority"
    :options="[
        { label: 'Low', value: 'low' },
        { label: 'Medium', value: 'medium' },
        { label: 'High', value: 'high' },
    ]"
/>
```

### `UiTypeaheadSelect`
Searchable typeahead select component for large option lists or async lookups.

```vue
<UiTypeaheadSelect
    v-model="form.customerId"
    label="Customer"
    placeholder="Search customer..."
    :options="customers"
    option-label="name"
    option-value="id"
/>
```

### `UiModal`
Generic modal dialog with `v-model` open state.

```vue
<UiModal v-model="isOpen" title="Edit Record">
    <p class="text-sm">Modal body content.</p>
    <template #footer>
        <UiButton variant="secondary" @click="isOpen = false">Cancel</UiButton>
        <UiButton variant="primary" @click="submit">Confirm</UiButton>
    </template>
</UiModal>
```

### `UiConfirmModal`
Confirmation dialog for destructive or critical actions.

```vue
<UiConfirmModal
    v-model="showDeleteConfirm"
    title="Delete Ticket"
    message="Are you sure you want to delete this ticket? This action cannot be undone."
    confirm-label="Delete"
    @confirm="deleteTicket"
/>
```

### Other Shared Components
- `BaseButton`: Legacy/base button component.
- `LanguageSwitcher`: Locale switcher (`pt-BR` / `en`).
- `UserPreferencesModal`: User preferences modal.
