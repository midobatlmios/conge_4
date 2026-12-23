import { usePage } from '@inertiajs/react';

/**
 * True when every company shares one address (a host without subdomains):
 * the account that signs in chooses the company (CompanyHost::single()).
 */
export function useSingleAddress(): boolean {
    return (usePage().props as { singleAddress?: boolean }).singleAddress ?? false;
}
