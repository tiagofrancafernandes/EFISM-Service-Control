import type { PortalServiceOrder, TicketStatus } from '../types/api';

export const PROGRESS_STEPS = ['received', 'analysis', 'technician', 'completed'] as const;
export type ProgressStep = (typeof PROGRESS_STEPS)[number];
export type ProgressStepState = 'done' | 'current' | 'upcoming';

export interface PortalProgress {
    currentIndex: number;
    currentStep: ProgressStep;
    steps: Array<{ key: ProgressStep; state: ProgressStepState }>;
    /** The ticket is paused waiting for the client (the one case where the next move is theirs). */
    waitingForClient: boolean;
    /** Next visit, when a not yet started service order is scheduled. */
    scheduledFor: string | null;
}

const FINAL_TICKET_STATUSES: TicketStatus[] = ['resolved', 'closed'];

function hasStatus(orders: PortalServiceOrder[], status: PortalServiceOrder['status']): boolean {
    return orders.some((order) => order.status === status);
}

function resolveIndex(status: TicketStatus, orders: PortalServiceOrder[]): number {
    const hasActiveOrder = orders.some((order) => ['pending', 'scheduled', 'in_progress'].includes(order.status));

    if (FINAL_TICKET_STATUSES.includes(status)) {
        return 3;
    }

    if (hasStatus(orders, 'in_progress')) {
        return 2;
    }

    if (!hasActiveOrder && hasStatus(orders, 'completed')) {
        return 3;
    }

    if (status === 'open' && !hasActiveOrder) {
        return 0;
    }

    return 1;
}

function resolveScheduledFor(orders: PortalServiceOrder[]): string | null {
    const upcoming = orders
        .filter((order) => order.status === 'scheduled' && order.scheduled_for !== null)
        .map((order) => order.scheduled_for as string)
        .sort();

    return upcoming[0] ?? null;
}

/**
 * Maps the ticket status and its service orders onto the four client-facing stages:
 * Received -> In analysis -> Technician on the way -> Completed.
 */
export function resolvePortalProgress(status: TicketStatus, orders: PortalServiceOrder[] = []): PortalProgress {
    const currentIndex = resolveIndex(status, orders);
    const isFinished = currentIndex === PROGRESS_STEPS.length - 1;

    return {
        currentIndex,
        currentStep: PROGRESS_STEPS[currentIndex],
        steps: PROGRESS_STEPS.map((key, index) => {
            if (index < currentIndex || (isFinished && index === currentIndex)) {
                return { key, state: 'done' as const };
            }

            if (index === currentIndex) {
                return { key, state: 'current' as const };
            }

            return { key, state: 'upcoming' as const };
        }),
        waitingForClient: status === 'waiting_client',
        scheduledFor: resolveScheduledFor(orders),
    };
}
