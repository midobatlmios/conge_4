import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { t } from '@/lib/i18n';
import { Download } from 'lucide-react';

/** On a client's own server (no Abonnement page): everything the company has, as a ZIP. */
export default function DataExportCard() {
    return (
        <Card className="print:hidden">
            <CardHeader>
                <CardTitle>{t('Récupérer les données')}</CardTitle>
                <CardDescription>
                    {t('Téléchargez à tout moment toutes les données de votre entreprise : un fichier CSV par table et les documents déposés.')}{' '}
                    {t('Les données protégées (CIN, RIB, salaires) y sont en clair : gardez ce fichier dans un endroit sûr.')}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <Button variant="outline" asChild>
                    <a href={route('admin.subscription.export')} download>
                        <Download className="size-4" aria-hidden />
                        {t('Télécharger toutes les données (ZIP)')}
                    </a>
                </Button>
            </CardContent>
        </Card>
    );
}
