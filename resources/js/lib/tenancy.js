import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

/**
 * The organization being worked in, by name, for the admin page headers. Null unless the site is multi-tenant and the
 * person belongs to several organizations: with only one there is nothing to tell apart.
 */
export function useCurrentOrganizationName() {
    const page = usePage();

    return computed(() => {
        const tenancy = page.props.tenancy;

        return tenancy?.organizations.length > 1 ? tenancy.current?.name ?? null : null;
    });
}
