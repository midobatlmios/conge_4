import { formatDate } from '@/components/employees/personal-data';
import AuthLayout from '@/layouts/auth-layout';
import { useT } from '@/lib/i18n';
import { Head } from '@inertiajs/react';
import { BadgeCheck, Ban, SearchX } from 'lucide-react';

interface VerifyProps {
    /** null: no attestation has this code. */
    attestation: {
        revoked: boolean;
        revoked_at: string | null;
        type_label: string;
        number: string;
        issued_at: string;
        company: string;
        initials: string;
    } | null;
}

/**
 * Behind the QR code of an attestation, for whoever received it (no sign-in):
 * genuine, revoked, or unknown. Initials only, no other personal data.
 */
export default function VerifyAttestation({ attestation }: VerifyProps) {
    const t = useT();

    if (attestation === null) {
        return (
            <AuthLayout
                title={t('Attestation introuvable')}
                description={t("Aucune attestation ne correspond à ce code. Vérifiez l'adresse imprimée sous le QR code, ou contactez l'entreprise.")}
            >
                <Head title={t('Attestation introuvable')} />
                <SearchX className="text-muted-foreground mx-auto h-14 w-14" aria-hidden />
            </AuthLayout>
        );
    }

    const { revoked } = attestation;
    const title = revoked ? t('Attestation révoquée') : t('Attestation authentique');
    const details = [
        [t('Document'), t(attestation.type_label)],
        [t('Numéro'), attestation.number],
        [t('Date de délivrance'), formatDate(attestation.issued_at)],
        [t("Initiales de l'employé"), attestation.initials],
    ];

    return (
        <AuthLayout
            title={title}
            description={
                revoked
                    ? t("Délivrée par :company, puis révoquée le :date. Ce document n'est plus valable.", {
                          company: attestation.company,
                          date: formatDate(attestation.revoked_at),
                      })
                    : t('Cette attestation a bien été délivrée par :company et elle est toujours valable.', { company: attestation.company })
            }
        >
            <Head title={title} />
            <div className="space-y-6">
                {revoked ? (
                    <Ban className="mx-auto h-14 w-14 text-red-700 dark:text-red-400" aria-hidden />
                ) : (
                    <BadgeCheck className="mx-auto h-14 w-14 text-green-700 dark:text-green-400" aria-hidden />
                )}
                <dl className="divide-y rounded-md border text-sm">
                    {details.map(([label, value]) => (
                        <div key={label} className="flex justify-between gap-4 px-4 py-2.5">
                            <dt className="text-muted-foreground">{label}</dt>
                            <dd className="text-end font-medium">
                                <bdi>{value}</bdi>
                            </dd>
                        </div>
                    ))}
                </dl>
                <p className="text-muted-foreground text-xs">
                    {t(
                        "Comparez ces informations avec le document reçu : si elles diffèrent, il a été modifié. Pour protéger l'employé, son nom complet, sa CIN et son salaire ne sont pas affichés ; en cas de doute, contactez l'entreprise.",
                    )}
                </p>
            </div>
        </AuthLayout>
    );
}
