import { computed, ref } from 'vue';
import type { FieldServiceOrder, Paginated, SlaStateValue, Ticket } from '../types/api';
import type { QueryValue } from '../utils/ticketQuery';

export interface DashboardApi {
    tickets(query: Record<string, QueryValue>): Promise<Paginated<Ticket>>;
    orders(query: Record<string, QueryValue>): Promise<Paginated<FieldServiceOrder>>;
}

export const DASHBOARD_STATUSES = ['open', 'in_progress', 'waiting_client', 'waiting_part'] as const;
export const SLA_SAMPLE_SIZE = 100;
const AT_RISK_STATES: SlaStateValue[] = ['warning', 'breached'];

export interface DashboardCounters {
    byStatus: Record<(typeof DASHBOARD_STATUSES)[number], number | null>;
    unassigned: number | null;
    mine: number | null;
    ordersToday: number | null;
    ordersInProgress: number | null;
    ordersToSchedule: number | null;
}

function totalOf(result: PromiseSettledResult<{ meta: { total: number } }>): number | null {
    if (result.status === 'rejected') {
        return null;
    }

    return result.value.meta.total;
}

/** [start, end] of the day containing `date`, as ISO strings. */
export function dayBounds(date: Date): { from: string; to: string } {
    const start = new Date(date);
    const end = new Date(date);

    start.setHours(0, 0, 0, 0);
    end.setHours(23, 59, 59, 999);

    return { from: start.toISOString(), to: end.toISOString() };
}

/**
 * Agent dashboard built only from existing list endpoints: every counter is the `meta.total` of a one item page.
 * SLA risk comes from a sample of the newest active tickets because the API has no SLA filter; `isSlaSampled`
 * tells the screen when the sample is smaller than the whole queue. Each block fails on its own (null = unknown).
 */
export function useAgentDashboard(api: DashboardApi, options: { canSeeOrders: boolean; now?: () => Date }) {
    const now = options.now ?? (() => new Date());

    const counters = ref<DashboardCounters>({
        byStatus: { open: null, in_progress: null, waiting_client: null, waiting_part: null },
        unassigned: null,
        mine: null,
        ordersToday: null,
        ordersInProgress: null,
        ordersToSchedule: null,
    });
    const atRisk = ref<Ticket[]>([]);
    const todayOrders = ref<FieldServiceOrder[]>([]);
    const activeTotal = ref(0);
    const isLoading = ref(false);
    const hasLoaded = ref(false);
    const hasFailed = ref(false);

    const isSlaSampled = computed(() => activeTotal.value > SLA_SAMPLE_SIZE);

    async function load(): Promise<void> {
        isLoading.value = true;

        const active = DASHBOARD_STATUSES.join(',');
        const { from, to } = dayBounds(now());
        const count = { per_page: 1 };
        const orderCount = options.canSeeOrders;

        const ticketQueries = [
            ...DASHBOARD_STATUSES.map((status) => api.tickets({ ...count, status })),
            api.tickets({ ...count, status: active, unassigned: 1 }),
            api.tickets({ ...count, status: active, mine: 1 }),
            api.tickets({ per_page: SLA_SAMPLE_SIZE, status: active, sort: '-created_at' }),
        ];
        const orderQueries = orderCount
            ? [
                  api.orders({
                      per_page: 100,
                      scheduled_from: from,
                      scheduled_to: to,
                      status: 'scheduled,in_progress',
                  }),
                  api.orders({ ...count, status: 'in_progress' }),
                  api.orders({ ...count, status: 'pending' }),
              ]
            : [];

        const settled = await Promise.allSettled([...ticketQueries, ...orderQueries]);
        const ticketResults = settled.slice(0, ticketQueries.length) as Array<PromiseSettledResult<Paginated<Ticket>>>;
        const orderResults = settled.slice(ticketQueries.length) as Array<
            PromiseSettledResult<Paginated<FieldServiceOrder>>
        >;

        DASHBOARD_STATUSES.forEach((status, index) => {
            counters.value.byStatus[status] = totalOf(ticketResults[index]);
        });
        counters.value.unassigned = totalOf(ticketResults[4]);
        counters.value.mine = totalOf(ticketResults[5]);

        const sample = ticketResults[6];

        if (sample.status === 'fulfilled') {
            activeTotal.value = sample.value.meta.total;
            atRisk.value = sample.value.data
                .filter((ticket) => AT_RISK_STATES.includes(ticket.sla_state))
                .sort((left, right) => Number(right.sla_state === 'breached') - Number(left.sla_state === 'breached'));
        } else {
            atRisk.value = [];
        }

        if (orderCount) {
            const [today, running, toSchedule] = orderResults;

            todayOrders.value = today.status === 'fulfilled' ? today.value.data : [];
            counters.value.ordersToday = totalOf(today);
            counters.value.ordersInProgress = totalOf(running);
            counters.value.ordersToSchedule = totalOf(toSchedule);
        }

        hasFailed.value = settled.every((result) => result.status === 'rejected');
        isLoading.value = false;
        hasLoaded.value = true;
    }

    return { counters, atRisk, todayOrders, isSlaSampled, isLoading, hasLoaded, hasFailed, load };
}
