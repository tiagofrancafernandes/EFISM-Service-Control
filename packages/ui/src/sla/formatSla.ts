export type SlaStateName = 'none' | 'ok' | 'warning' | 'breached' | 'paused';

export interface SlaDisplay {
    /** i18n key of the state label. */
    labelKey: string;
    /** Formatted duration (e.g. "2h 30m"), or null when the state carries no time information. */
    time: string | null;
    /** True when `time` is how long the target is overdue. */
    isOverdue: boolean;
    variant: 'neutral' | 'success' | 'warning' | 'danger' | 'info';
    icon: string;
}

const STATE_VARIANTS: Record<SlaStateName, SlaDisplay['variant']> = {
    none: 'neutral',
    ok: 'success',
    warning: 'warning',
    breached: 'danger',
    paused: 'info',
};

const STATE_ICONS: Record<SlaStateName, string> = {
    none: 'tabler:clock-off',
    ok: 'tabler:clock-check',
    warning: 'tabler:clock-exclamation',
    breached: 'tabler:alarm-off',
    paused: 'tabler:player-pause',
};

/**
 * Formats a number of minutes as "Xh Ym" (the API counts business minutes, so days are not derived here).
 */
export function formatSlaDuration(totalMinutes: number): string {
    const minutes = Math.abs(Math.trunc(totalMinutes));
    const hours = Math.floor(minutes / 60);
    const rest = minutes % 60;

    if (hours === 0) {
        return `${rest}m`;
    }

    if (rest === 0) {
        return `${hours}h`;
    }

    return `${hours}h ${rest}m`;
}

/**
 * Pure view model of the SLA badge, derived from the `sla_state` and `sla_remaining_minutes` API fields.
 */
export function describeSla(state: SlaStateName, remainingMinutes: number | null): SlaDisplay {
    const base = {
        labelKey: `sla.state.${state}`,
        variant: STATE_VARIANTS[state],
        icon: STATE_ICONS[state],
    };

    if (state === 'none' || remainingMinutes === null) {
        return { ...base, time: null, isOverdue: false };
    }

    if (state === 'breached') {
        return { ...base, time: formatSlaDuration(remainingMinutes), isOverdue: remainingMinutes < 0 };
    }

    if (remainingMinutes < 0) {
        return { ...base, time: null, isOverdue: false };
    }

    return { ...base, time: formatSlaDuration(remainingMinutes), isOverdue: false };
}
