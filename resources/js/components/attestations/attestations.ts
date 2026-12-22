import { toastErrors } from '@/components/app-toaster';
import { promptValue } from '@/components/confirm-dialog';
import { t } from '@/lib/i18n';
import { router } from '@inertiajs/react';

/** An attestation as Attestation::present() sends it. */
export type Attestation = {
    id: number;
    user_id: number;
    name: string | null;
    type: 'travail' | 'salaire';
    type_label: string;
    purpose: string | null;
    status: 'demandee' | 'delivree' | 'refusee' | 'revoquee';
    status_label: string;
    number: string | null;
    requested_at: string;
    /** Asked by the employee (otherwise created by HR). */
    requested_by_employee: boolean;
    issued_at: string | null;
    handled_by: string | null;
    refusal_reason: string | null;
    revoked_at: string | null;
    revoked_by: string | null;
    revocation_reason: string | null;
    /** HR list only: what blocks issuing it. */
    missing?: string[];
};

export type TypeOption = { value: Attestation['type']; label: string };

export const STATUS_CLASS: Record<Attestation['status'], string> = {
    demandee: 'border-orange-500 text-orange-700 dark:text-orange-400',
    delivree: 'border-green-600 text-green-700 dark:text-green-400',
    refusee: 'border-red-500 text-red-700 dark:text-red-400',
    revoquee: 'border-red-500 text-red-700 dark:text-red-400',
};

export const pdfUrl = (attestation: Attestation) => `/attestations/${attestation.id}/pdf`;

/** Asks why, then revokes: no more PDF, and the page behind its QR code says "révoquée". */
export async function revokeAttestation(attestation: Attestation): Promise<void> {
    const reason = await promptValue({
        title: t("Révoquer l'attestation n° :p0 ?", { p0: attestation.number }),
        description: t(
            "La page de vérification du QR code indiquera qu'elle n'est plus valable, et le PDF ne sera plus téléchargeable. L'employé est prévenu avec ce motif. C'est définitif : vous pourrez en délivrer une nouvelle.",
        ),
        label: t('Motif de la révocation'),
        multiline: true,
        required: true,
        confirmLabel: t('Révoquer'),
        destructive: true,
    });
    if (!reason) return;
    router.put(`/admin/attestations/${attestation.id}/revoke`, { reason }, { preserveScroll: true, onError: toastErrors });
}

/** "Révoquée le 12/03/2026 par … : motif", under a revoked attestation. */
export function revocationText(attestation: Attestation, date: string): string {
    const by = attestation.revoked_by ? t(' par :name', { name: attestation.revoked_by }) : '';
    return `${t('Révoquée le :date', { date })}${by} : ${attestation.revocation_reason}`;
}
