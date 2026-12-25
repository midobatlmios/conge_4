import { CodeBlock } from './code-block';
import { answerOf, curl, exampleUrl, parameterRows, type Operation, type Spec } from './spec';
import { Inline, Paragraphs, Rows } from './text';

/** One address of the API, as the OpenAPI file describes it. */
export function Address({
    spec,
    path,
    operation,
    permissions,
}: {
    spec: Spec;
    path: string;
    operation: Operation;
    permissions: Record<string, string>;
}) {
    const parameters = parameterRows(spec, operation);
    const answer = answerOf(spec, operation);
    const permission = operation['x-permission'];

    return (
        <section aria-labelledby={operation.operationId} className="space-y-4 border-t pt-10">
            <h3 id={operation.operationId} className="scroll-mt-6 text-xl font-semibold">
                <a href={`#${operation.operationId}`} className="underline-offset-4 hover:underline">
                    {operation.summary}
                </a>
            </h3>
            <p className="font-mono text-sm break-words">
                <strong>GET</strong> {path}
            </p>
            <Paragraphs text={operation.description} />
            <p>
                {permission ? (
                    <>
                        Accès nécessaire : <strong>{permissions[permission]}</strong>.
                    </>
                ) : (
                    'Toutes les clés y ont accès.'
                )}
            </p>

            {parameters.length > 0 && (
                <>
                    <h4 className="pt-2 font-semibold">Paramètres</h4>
                    <Rows rows={parameters} />
                </>
            )}

            <h4 className="pt-2 font-semibold">Réponse</h4>
            <p>
                <Inline
                    text={answer.isList ? 'Une liste dans `data`, et `next` pour la page suivante. Chaque élément contient :' : 'Dans `data` :'}
                />
            </p>
            <Rows rows={answer.fields} />

            <h4 className="pt-2 font-semibold">Exemple</h4>
            <CodeBlock label="Appel" code={curl(exampleUrl(spec, path, operation))} />
            <CodeBlock label="Réponse" code={JSON.stringify(answer.example, null, 2)} />
        </section>
    );
}
