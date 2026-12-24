import { type NoticeSection, NoticeText } from '@/components/privacy/NoticeText';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { intlLocale, t } from '@/lib/i18n';

export interface NoticeVersion {
    number: number;
    at: string;
    must_accept: boolean;
    accepted: number;
    content: NoticeSection[];
}

/** Every version of the notice, newest first, with how many people accepted it. */
export default function NoticeVersions({ versions }: { versions: NoticeVersion[] }) {
    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Versions de la notice')}</CardTitle>
                <CardDescription>{t('Qui a accepté quelle version, et quand, est dans l’export Excel du registre des traitements.')}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
                {versions.map((version) => (
                    <details key={version.number} className="rounded-md border px-4 py-3">
                        <summary className="cursor-pointer text-sm">
                            <span className="font-medium">{t('Version :n', { n: version.number })}</span>{' '}
                            <span className="text-muted-foreground">
                                {t('depuis le :date, acceptée par :n personne(s)', {
                                    date: new Date(version.at).toLocaleDateString(intlLocale()),
                                    n: version.accepted,
                                })}
                            </span>{' '}
                            {!version.must_accept && <Badge variant="outline">{t('Détail corrigé, sans nouvelle lecture')}</Badge>}
                        </summary>
                        <div className="mt-4">
                            <NoticeText content={version.content} />
                        </div>
                    </details>
                ))}
            </CardContent>
        </Card>
    );
}
