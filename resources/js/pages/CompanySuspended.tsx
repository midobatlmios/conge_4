import { Button } from '@/components/ui/button';
import AuthLayout from '@/layouts/auth-layout';
import { useT } from '@/lib/i18n';
import { Head, router, usePage } from '@inertiajs/react';

/** Every page of a company suspended by the platform (8.30), for guests and signed-in users. */
export default function CompanySuspended() {
    const t = useT();
    const { auth } = usePage<{ auth: { user: { name: string } | null } }>().props;

    return (
        <AuthLayout title={t('Compte suspendu')} description={t("L'accès à cet espace est suspendu pour le moment. Vos données sont conservées.")}>
            <Head title={t('Compte suspendu')} />
            <div className="flex flex-col gap-4 text-center">
                <p className="text-muted-foreground text-sm">{t("Pour plus d'informations, contactez l'administrateur de votre entreprise.")}</p>
                {auth.user && (
                    <Button variant="outline" className="w-full" onClick={() => router.post(route('logout'))}>
                        {t('Se déconnecter')}
                    </Button>
                )}
            </div>
        </AuthLayout>
    );
}
