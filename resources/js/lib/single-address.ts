import { usePage } from '@inertiajs/react';

/**
 * True when every company shares one address (a host without subdomains):
 * the account that signs in chooses the company (CompanyHost::single()).
 */
export function useSingleAddress(): boolean {
    return (usePage().props as { singleAddress?: boolean }).singleAddress ?? false;
}

/** True on a client's own server: no subscription nor platform support (CompanyHost::onPremise()). */
export function useOnPremise(): boolean {
    return (usePage().props as { onPremise?: boolean }).onPremise ?? false;
}
