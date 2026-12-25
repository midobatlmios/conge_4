import { Address } from '@/components/api-docs/address';
import { CodeBlock } from '@/components/api-docs/code-block';
import { programs } from '@/components/api-docs/programs';
import { type Answer, curl, type Row, type Spec } from '@/components/api-docs/spec';
import { Inline, Rows } from '@/components/api-docs/text';
import { useAppName } from '@/lib/brand';
import { applyLocale } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/react';
import { type PropsWithChildren, useEffect } from 'react';

interface Props {
    /** The OpenAPI file, with this installation's address. */
    spec: Spec;
    specUrl: string;
    /** The public demo's key and address; null without a demo. */
    demo: { key: string; url: string; callsPerMinute: number } | null;
    callsPerMinute: number;
    /** What a key can be given access to: code => name on the « Connexions API » page. */
    permissions: Record<string, string>;
    problems: { code: string; status: number; message: string }[];
}

const DESCRIPTION =
    'Documentation de l’API : lire les employés, les demandes de congé, les absences et les soldes de congés d’une entreprise depuis un autre logiciel.';

/** A part of the page: its title is a link to itself, to send to someone. */
function Part({ id, title, children }: PropsWithChildren<{ id: string; title: string }>) {
    return (
        <section aria-labelledby={id} className="space-y-4 pt-14">
            <h2 id={id} className="scroll-mt-6 text-2xl font-semibold tracking-tight">
                <a href={`#${id}`} className="underline-offset-4 hover:underline">
                    {title}
                </a>
            </h2>
            {children}
        </section>
    );
}

const Title = ({ children }: PropsWithChildren) => <h3 className="pt-4 text-lg font-semibold">{children}</h3>;

/** A paragraph with `code` between backquotes. */
const P = ({ text }: { text: string }) => (
    <p>
        <Inline text={text} />
    </p>
);

const List = ({ items, ordered = false }: { items: string[]; ordered?: boolean }) => {
    const Tag = ordered ? 'ol' : 'ul';

    return (
        <Tag className={`space-y-2 ps-6 ${ordered ? 'list-decimal' : 'list-disc'}`}>
            {items.map((item) => (
                <li key={item}>
                    <Inline text={item} />
                </li>
            ))}
        </Tag>
    );
};

/**
 * How to connect a program to the API, for whoever writes it: open to
 * everyone, on every address. In French only. The addresses, parameters and
 * fields come from the OpenAPI file: change them there.
 */
export default function ApiDocumentation({ spec, specUrl, demo, callsPerMinute, permissions, problems }: Props) {
    const name = useAppName();
    const url = spec.servers[0].url;
    const addresses = Object.entries(spec.paths).map(([path, { get }]) => ({ path, operation: get }));
    const errors: Row[] = problems.map(({ code, status, message }) => ({ name: code, kind: String(status), text: message }));
    const errorExample = (spec.components.responses.InvalidParameters as Answer).content['application/json'].example;
    const parts: Record<string, string> = {
        commencer: 'Commencer',
        ...(demo && { essayer: 'Essayer sans compte' }),
        fonctionnement: 'Comment ça marche',
        exemple: 'Un exemple complet',
        adresses: 'Les adresses',
        erreurs: 'Les erreurs',
        'donnees-personnelles': 'Les données personnelles',
    };

    // Written in French, so from left to right, whatever the reader's language.
    applyLocale('fr');

    // The page is drawn after the browser looked for the part named in the address.
    useEffect(() => document.getElementById(window.location.hash.slice(1))?.scrollIntoView(), []);

    return (
        <div className="bg-background text-foreground min-h-svh">
            <Head title="Documentation de l’API">
                <meta name="description" content={DESCRIPTION} />
            </Head>
            <a
                href="#contenu"
                className="bg-background fixed start-4 top-4 z-50 -translate-y-20 rounded-md border px-4 py-2 text-sm focus:translate-y-0 print:hidden"
            >
                Aller au contenu
            </a>
            <header className="border-b">
                <div className="mx-auto flex max-w-6xl items-center px-5 py-4 md:px-8">
                    <Link href={route('home')} className="font-semibold underline-offset-4 hover:underline">
                        {name}
                    </Link>
                </div>
            </header>

            <div className="mx-auto max-w-6xl px-5 pb-24 md:px-8 lg:grid lg:grid-cols-[14rem_minmax(0,1fr)] lg:gap-16">
                <nav
                    aria-label="Sommaire"
                    className="pt-10 text-sm lg:sticky lg:top-0 lg:max-h-svh lg:self-start lg:overflow-y-auto lg:pb-10 print:hidden"
                >
                    <ul className="space-y-1">
                        {Object.entries(parts).map(([id, title]) => (
                            <li key={id}>
                                <a href={`#${id}`} className="inline-block py-1 underline-offset-4 hover:underline">
                                    {title}
                                </a>
                                {id === 'adresses' && (
                                    <ul className="text-muted-foreground ms-4">
                                        {addresses.map(({ operation }) => (
                                            <li key={operation.operationId}>
                                                <a
                                                    href={`#${operation.operationId}`}
                                                    className="hover:text-foreground inline-block py-1 underline-offset-4 hover:underline"
                                                >
                                                    {operation.summary}
                                                </a>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </li>
                        ))}
                    </ul>
                </nav>

                <main id="contenu" className="max-w-3xl leading-relaxed">
                    <div className="space-y-4 pt-10">
                        <h1 className="text-3xl font-semibold tracking-tight text-balance md:text-4xl">Documentation de l’API</h1>
                        <p>
                            Elle permet à un autre logiciel (paie, pointeuse, tableau de bord…) de lire les données RH d’une entreprise : employés,
                            demandes de congé, absences et soldes. Elle ne permet que de lire : rien ne peut être modifié par ce moyen.
                        </p>
                        <CodeBlock label="Adresse de base" code={url} />
                        <p>
                            Le{' '}
                            <a href={specUrl} className="underline underline-offset-4 hover:no-underline">
                                fichier OpenAPI
                            </a>{' '}
                            (version {spec.info.version}) s’ouvre dans Postman, Insomnia ou Swagger.
                        </p>
                    </div>

                    <Part id="commencer" title={parts.commencer}>
                        <ol className="list-decimal space-y-4 ps-6">
                            <li>
                                L’Administrateur de l’entreprise crée une clé dans son espace, page « Connexions API ». Il choisit ce qu’elle permet
                                de lire et jusqu’à quand. Elle n’est affichée qu’une fois.
                            </li>
                            <li className="space-y-4">
                                <P text="Vérifiez-la, en la mettant à la place de `VOTRE_CLE` :" />
                                <CodeBlock label="Vérifier la clé" code={curl(`${url}/key`)} />
                            </li>
                            <li className="space-y-4">
                                <P text="Lisez une première liste :" />
                                <CodeBlock label="Les employés" code={curl(`${url}/employees`)} />
                            </li>
                        </ol>
                    </Part>

                    {demo && (
                        <Part id="essayer" title={parts.essayer}>
                            <P
                                text={`L’entreprise de démonstration a une clé ouverte à tous. Ses données sont fictives et refaites chaque nuit. Chaque visiteur a droit à ${demo.callsPerMinute} appels par minute.`}
                            />
                            <CodeBlock label="Adresse de base de la démonstration" code={demo.url} />
                            <CodeBlock label="Clé de la démonstration" code={demo.key} />
                            <CodeBlock label="Deux employés de la démonstration" code={curl(`${demo.url}/employees?limit=2`, demo.key)} />
                        </Part>
                    )}

                    <Part id="fonctionnement" title={parts.fonctionnement}>
                        <Title>La clé</Title>
                        <P text="Elle va dans un en-tête de chaque appel, jamais dans l’adresse :" />
                        <CodeBlock label="En-tête" code="Authorization: Bearer VOTRE_CLE" />
                        <P text="Appelez l’API depuis un serveur et gardez-y la clé comme un mot de passe. Dans une page web ou une application mobile, n’importe qui pourrait la lire ; les appels faits par la page d’un autre site sont d’ailleurs bloqués. Si elle a pu être vue, l’Administrateur la retire et en crée une autre." />

                        <Title>Les pages</Title>
                        <P text="Une liste donne 100 éléments au plus, dans `data`. S’il en reste, `next` est l’adresse complète de la page suivante : appelez-la telle quelle, avec la même clé, jusqu’à ce que `next` vaille `null`." />

                        <Title>Rester à jour</Title>
                        <List
                            ordered
                            items={[
                                'La première fois, lisez tout. Notez l’heure à laquelle cette lecture a commencé.',
                                'Ensuite, ne demandez que ce qui a changé depuis cette heure, avec `updated_since`, et notez l’heure de début de cette nouvelle lecture.',
                                'Pour les congés, lisez aussi `/leaves/deleted` depuis la même heure : une demande supprimée n’est plus dans `/leaves`.',
                                'Relisez tout de temps en temps, par exemple une fois par semaine : le nombre de jours d’un congé change quand un jour férié est ajouté, sans que la demande soit modifiée.',
                            ]}
                        />

                        <Title>Les dates et les nombres</Title>
                        <List
                            items={[
                                'Une date s’écrit `2026-12-24`. Une heure est toujours en temps universel (UTC) : `2026-12-24T08:00:00Z`.',
                                'Dans une adresse, écrivez les heures avec `Z`. Un décalage comme `+01:00` est accepté s’il est écrit `%2B01:00`.',
                                'Les jours de congé se comptent en demi-journées : attendez-vous à `3.5`.',
                            ]}
                        />

                        <Title>Les limites</Title>
                        <P
                            text={`Chaque clé a droit à ${callsPerMinute} appels par minute. L’en-tête \`X-RateLimit-Remaining\` dit combien il en reste. Au-delà, la réponse est une erreur \`429\` : attendez le nombre de secondes donné par l’en-tête \`Retry-After\`.`}
                        />

                        <Title>Les évolutions</Title>
                        <P text="Des champs et des codes peuvent s’ajouter : ignorez ceux que vous ne connaissez pas. Un champ existant ne sera ni retiré ni renommé dans `/v1`." />
                    </Part>

                    <Part id="exemple" title={parts.exemple}>
                        <P text="Ces deux programmes font la même chose : lire tous les employés, page après page. La clé est dans la variable d’environnement `API_KEY`, pas dans le code." />
                        {programs(`${url}/employees`).map(({ label, code }) => (
                            <CodeBlock key={label} label={label} code={code} />
                        ))}
                    </Part>

                    <Part id="adresses" title={parts.adresses}>
                        <P text="Toutes se lisent avec `GET`. Un paramètre inconnu, vide ou mal écrit est refusé, plutôt qu’ignoré. Les champs décrits ici sont toujours présents : `null` veut dire que l’information manque, ou que la clé n’y a pas accès." />
                        <div className="space-y-12 pt-4">
                            {addresses.map(({ path, operation }) => (
                                <Address key={path} spec={spec} path={path} operation={operation} permissions={permissions} />
                            ))}
                        </div>
                    </Part>

                    <Part id="erreurs" title={parts.erreurs}>
                        <P text="Une erreur a toujours cette forme. Votre programme lit `code`, qui ne change jamais ; `message` est pour la personne qui le lit. `fields` n’est là que pour `invalid_parameters`." />
                        <CodeBlock label="Une erreur" code={JSON.stringify(errorExample, null, 2)} />
                        <Rows rows={errors} />
                        <P text="Réessayez plus tard après `too_many_calls`, `server_error` ou `unavailable`. Pour les autres, réessayer sans rien changer donnera la même réponse." />
                    </Part>

                    <Part id="donnees-personnelles" title={parts['donnees-personnelles']}>
                        <List
                            items={[
                                'Ne sont jamais disponibles : CIN, n° CNSS, RIB, salaires, adresse et téléphone personnels, certificats médicaux et autres documents, dossiers disciplinaires.',
                                `Le motif d’une absence demande un accès à part, « ${permissions.reasons} », parce qu’il peut révéler une maladie. Sans lui, \`type\`, \`kind\` et \`leave_id\` valent \`null\`.`,
                                'Les lectures sont enregistrées : l’Administrateur voit ce que chaque clé a lu, et quand.',
                                'Celui qui reçoit ces données doit les protéger à son tour, ne s’en servir que pour ce qui est convenu avec l’entreprise, et les supprimer quand elles ne servent plus (loi 09-08).',
                            ]}
                        />
                    </Part>
                </main>
            </div>
        </div>
    );
}
