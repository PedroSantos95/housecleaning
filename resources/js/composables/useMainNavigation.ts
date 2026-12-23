import { usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    House,
    ListChecks,
    SquareCheckBig,
    Trophy,
} from '@lucide/vue';
import type { ComputedRef } from 'vue';
import { computed } from 'vue';
import { t } from '@/lib/i18n';
import { calendar, dashboard, leaderboard, tasks } from '@/routes';
import { show } from '@/routes/household';
import type { NavItem } from '@/types';

/** The main entries. Empty until the person has a household. */
export function useMainNavigation(): ComputedRef<NavItem[]> {
    const page = usePage();

    return computed(() =>
        page.props.auth.household === null
            ? []
            : [
                  {
                      title: t('nav.today'),
                      href: dashboard(),
                      icon: SquareCheckBig,
                  },
                  {
                      title: t('nav.calendar'),
                      href: calendar(),
                      icon: CalendarDays,
                  },
                  {
                      title: t('nav.leaderboard'),
                      href: leaderboard(),
                      icon: Trophy,
                  },
                  { title: t('nav.tasks'), href: tasks(), icon: ListChecks },
                  { title: t('nav.household'), href: show(), icon: House },
              ],
    );
}
